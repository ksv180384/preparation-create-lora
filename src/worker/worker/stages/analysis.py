import hashlib
import os
import re
from pathlib import Path
from threading import Event
from uuid import UUID

from PIL import Image, ImageFilter, ImageOps, ImageStat

from worker.errors import ModelFailure
from worker.stages import yoloe
from worker.stages.appearance import appearance
from worker.stages.images import MAX_PIXELS, srgb
from worker.stages.people import detect


def quality(image: Image.Image) -> dict:
    gray = image.convert("L")
    grid = gray.resize((9, 8), Image.Resampling.LANCZOS).tobytes()
    bits = 0
    for y in range(8):
        for x in range(8):
            i = y * 9 + x
            bits = bits * 2 + int(grid[i] > grid[i + 1])
    gray.thumbnail((768, 768))
    edges = gray.filter(ImageFilter.Kernel((3, 3), (0, 1, 0, 1, -4, 1, 0, 1, 0), 1, 128))
    if min(edges.size) > 2:
        edges = edges.crop((1, 1, edges.width - 1, edges.height - 1))
    return {
        "dhash": f"{bits:016x}",
        "width": image.width,
        "height": image.height,
        "sharpness": round(ImageStat.Stat(edges).var[0], 3),
    }


def analyze(attempt: dict, lost: Event, root: Path) -> dict:
    digest = attempt["inputs"]["source_sha256"]
    if not re.fullmatch(r"[a-f0-9]{64}", digest):
        raise ValueError("Invalid source key")
    path = Path(os.getenv("ORIGINALS_ROOT", "/studio/originals")) / digest[:2] / digest
    with path.open("rb") as stream:
        if hashlib.file_digest(stream, "sha256").hexdigest() != digest:
            raise ValueError("Source checksum changed")
        stream.seek(0)
        with Image.open(stream, formats=["PNG", "JPEG", "WEBP"]) as original:
            if (
                original.width * original.height > MAX_PIXELS
                or getattr(original, "n_frames", 1) != 1
            ):
                raise ValueError("Unsupported image")
            image, _ = srgb(ImageOps.exif_transpose(original))
    if lost.is_set():
        raise InterruptedError
    if attempt["stage"] in {"cv_yoloe", "yoloe_mask"}:
        if attempt["inputs"].get("algorithm") != yoloe.ALGORITHM:
            raise ModelFailure("YOLOE_VERSION_MISMATCH")
        hits, device, size = yoloe.infer(image, lost)
        if lost.is_set():
            raise InterruptedError
        if attempt["stage"] == "cv_yoloe":
            return {"result": yoloe.decision(image, hits, device)}
        box = attempt["inputs"]["box"]
        hit = max(hits, key=lambda item: yoloe.overlap(item.box, box), default=None)
        if hit is None or yoloe.overlap(hit.box, box) < 0.65:
            raise ModelFailure("YOLOE_INSTANCE_MISSING")
        directory = root / str(UUID(attempt["attempt_id"]))
        directory.mkdir(mode=0o700, exist_ok=True)
        path = directory / "result.png"
        with path.open("xb") as stream:
            yoloe.render_mask(hit, size, image.size).save(stream, "PNG", bits=1)
        with path.open("rb") as stream:
            return {
                "filename": path.name,
                "bytes": path.stat().st_size,
                "sha256": hashlib.file_digest(stream, "sha256").hexdigest(),
            }
    if attempt["stage"] == "cv_embedding":
        return {"result": appearance(image, attempt["inputs"].get("domain", ""))}
    return {"result": detect(image) if attempt["stage"] == "cv_people" else quality(image)}
