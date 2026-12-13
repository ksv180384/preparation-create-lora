"""Offline instance detection for rendered characters, using independent visual prompts."""

import gc
import hashlib
import logging
import os
from dataclasses import dataclass
from pathlib import Path
from threading import Event

import numpy as np
from PIL import Image

from worker.errors import ModelFailure
from worker.stages.people import uncertain_composition

MODELS = Path(__file__).resolve().parents[2] / "models"
WEIGHTS = "585f5ec9028fd358035da8d860c27c56be285a795cba2076fba536a4391c2c83"
PROMPTS = "237b9764c51fdaf4b9a56ab49367e7aa3a3dea62f57a0da8decac0c55959462b"
ALGORITHM = "yoloe26m-585f5ec9-vp237b9764-tiles640-v1"
MIN_SCORE = 0.035


@dataclass
class Instance:
    box: list[float]
    confidence: float
    mask: Image.Image
    offset: tuple[int, int]


def overlap(a: list[float], b: list[float]) -> float:
    area = max(0, min(a[2], b[2]) - max(a[0], b[0])) * max(0, min(a[3], b[3]) - max(a[1], b[1]))
    union = (a[2] - a[0]) * (a[3] - a[1]) + (b[2] - b[0]) * (b[3] - b[1]) - area
    return area / union if union else 0.0


def windows(w: int, h: int):
    yield (0, 0, w, h)
    if min(w, h) < 128:
        return
    tw, th = round(0.6 * w), round(0.6 * h)
    for x, y in [
        (0, 0),
        (w - tw, 0),
        (0, h - th),
        (w - tw, h - th),
        ((w - tw) // 2, (h - th) // 2),
    ]:
        yield (x, y, x + tw, y + th)
    if min(w, h) >= 256:
        tw, th = round(0.42 * w), round(0.42 * h)
        for x in (0, (w - tw) // 2, w - tw):
            for y in (0, (h - th) // 2, h - th):
                yield (x, y, x + tw, y + th)


def checked(name: str, expected: str) -> Path:
    path = MODELS / name
    with path.open("rb") as stream:
        if hashlib.file_digest(stream, "sha256").hexdigest() != expected:
            raise ModelFailure("YOLOE_CHECKSUM")
    return path


def infer(image: Image.Image, lost: Event) -> tuple[list[Instance], str, tuple[int, int]]:
    os.environ.setdefault("YOLO_CONFIG_DIR", "/tmp")
    os.environ["YOLO_AUTOINSTALL"] = "false"
    os.environ["YOLO_OFFLINE"] = "true"
    try:
        import torch
        from ultralytics import YOLOE
    except (ImportError, OSError, RuntimeError) as exc:
        raise ModelFailure("YOLOE_UNAVAILABLE") from exc
    requested = os.getenv("YOLOE_DEVICE", "auto")
    if requested not in {"auto", "cpu", "cuda"}:
        raise ModelFailure("YOLOE_INVALID_DEVICE")
    device = "cpu" if requested == "cpu" or not torch.cuda.is_available() else "cuda"
    if requested == "cuda" and device != "cuda":
        raise ModelFailure("YOLOE_CUDA_UNAVAILABLE")
    try:
        if device == "cpu":
            torch.set_num_threads(min(torch.get_num_threads(), 4))
        model = YOLOE(str(checked("yoloe-26m-seg.pt", WEIGHTS)))
        embeddings = np.load(checked("yoloe-visual.npy", PROMPTS), allow_pickle=False)
        model.set_classes(["robot", "soldier", "mannequin"], torch.from_numpy(embeddings))
        return predict(model, image, device, lost)
    except InterruptedError:
        raise
    except (RuntimeError, OSError, ImportError) as exc:
        logging.getLogger(__name__).exception("YOLOE inference failed")
        raise ModelFailure("YOLOE_INFERENCE_FAILED") from exc
    finally:
        model = None
        gc.collect()
        if device == "cuda":
            torch.cuda.empty_cache()


def predict(model, image: Image.Image, device: str, lost: Event):
    rgb = image.convert("RGB")
    rgb.thumbnail((1280, 1280), Image.Resampling.LANCZOS)
    w, h = rgb.size
    candidates = []
    for x, y, right, bottom in windows(w, h):
        if lost.is_set():
            raise InterruptedError
        tile = rgb.crop((x, y, right, bottom))
        result = model.predict(
            tile,
            imgsz=640,
            conf=MIN_SCORE,
            device=device,
            verbose=False,
            save=False,
            retina_masks=True,
            max_det=16,
        )[0]
        if result.masks is None:
            continue
        for row, mask in zip(
            result.boxes.data.cpu().tolist(), result.masks.data.cpu().numpy(), strict=True
        ):
            left, top, r, b, score, _ = row
            if (
                (x and left < 2)
                or (y and top < 2)
                or (right < w and r > tile.width - 2)
                or (bottom < h and b > tile.height - 2)
            ):
                continue
            box = [(left + x) / w, (top + y) / h, (r + x) / w, (b + y) / h]
            binary = Image.fromarray(mask.astype(np.uint8) * 255)
            bounds = binary.getbbox()
            if bounds:
                candidates.append(
                    Instance(box, score, binary.crop(bounds), (x + bounds[0], y + bounds[1]))
                )
    instances = []
    for candidate in sorted(candidates, key=lambda hit: -hit.confidence):
        if all(overlap(candidate.box, kept.box) < 0.45 for kept in instances):
            instances.append(candidate)
    return instances, device, rgb.size


def decision(image: Image.Image, instances: list[Instance], backend: str) -> dict:
    boxes = [
        {"box": [round(x, 6) for x in hit.box], "confidence": round(hit.confidence, 5)}
        for hit in instances
    ]
    confidence = min((box["confidence"] for box in boxes), default=0.0)
    weak = sum(box["confidence"] < 0.55 for box in boxes)
    return {
        "count": len(boxes) or None,
        "confidence": confidence,
        "weak_count": weak,
        "ambiguous": bool(weak) or uncertain_composition(image, boxes, 0),
        "boxes": boxes,
        "state": "detected" if boxes else "unknown",
        "backend": backend,
    }


def render_mask(
    instance: Instance, canvas_size: tuple[int, int], original_size: tuple[int, int]
) -> Image.Image:
    binary = Image.new("L", canvas_size)
    binary.paste(instance.mask, instance.offset)
    return binary.resize(original_size, Image.Resampling.NEAREST)
