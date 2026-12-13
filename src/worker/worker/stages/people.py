import hashlib
from functools import lru_cache
from pathlib import Path

import cv2
import numpy as np
from PIL import Image, ImageOps

MODEL = Path(__file__).resolve().parents[2] / "models/nanodet.onnx"


@lru_cache(maxsize=2)
def network(cpu_only: bool = False):
    with MODEL.open("rb") as stream:
        checksum = hashlib.file_digest(stream, "sha256").hexdigest()
    if checksum != "4b82da9944b88577175ee23a459dce2e26e6e4be573def65b1055dc2d9720186":
        raise ValueError("Unexpected NanoDet weights")
    model = cv2.dnn.readNetFromONNX(str(MODEL))
    backend = "cpu"
    if not cpu_only and cv2.dnn.DNN_TARGET_CUDA in cv2.dnn.getAvailableTargets(
        cv2.dnn.DNN_BACKEND_CUDA
    ):
        model.setPreferableBackend(cv2.dnn.DNN_BACKEND_CUDA)
        model.setPreferableTarget(cv2.dnn.DNN_TARGET_CUDA)
        backend = "cuda"
    return model, backend


def detect(image: Image.Image, cpu_only: bool = False) -> dict:
    try:
        return _infer(image, cpu_only)
    except cv2.error as error:
        raise ValueError("Person inference failed") from error


def _infer(image: Image.Image, cpu_only: bool) -> dict:
    resized = ImageOps.contain(image.convert("RGB"), (416, 416))
    x, y = (416 - resized.width) // 2, (416 - resized.height) // 2
    canvas = Image.new("RGB", (416, 416))
    canvas.paste(resized, (x, y))
    pixels = np.asarray(canvas, dtype=np.float32)
    pixels = (pixels - np.float32([103.53, 116.28, 123.675])) / np.float32([57.375, 57.12, 58.395])
    net, backend = network(cpu_only)
    net.setInput(cv2.dnn.blobFromImage(pixels))
    outputs = net.forward(net.getUnconnectedOutLayersNames())
    boxes, scores = [], []
    for classes, offsets in zip(outputs[::2], outputs[1::2], strict=True):
        classes = classes.reshape(-1, 80)
        side = int(np.sqrt(len(classes)))
        stride = 416 // side
        indices = np.flatnonzero((classes[:, 0] >= 0.25) & (classes.argmax(axis=1) == 0))
        logits = offsets.reshape(-1, 4, 8)[indices]
        prob = np.exp(logits - logits.max(axis=2, keepdims=True))
        bounds = (prob @ np.arange(8)) / prob.sum(axis=2) * stride
        for index, (left, top, right, bottom) in zip(indices, bounds, strict=True):
            cx = (index % side + 0.5) * stride - 0.5
            cy = (index // side + 0.5) * stride - 0.5
            boxes.append([cx - left, cy - top, left + right, top + bottom])
            scores.append(float(classes[index, 0]))
    hits = []
    for i in np.asarray(cv2.dnn.NMSBoxes(boxes, scores, 0.25, 0.55)).flatten():
        bx, by, w, h = boxes[i]
        rect = np.clip(
            [
                (bx - x) / resized.width,
                (by - y) / resized.height,
                (bx + w - x) / resized.width,
                (by + h - y) / resized.height,
            ],
            0,
            1,
        )
        hits.append({"box": rect.round(5).tolist(), "confidence": round(scores[i], 5)})
    weak_count = sum(hit["confidence"] < 0.5 for hit in hits)
    hits = [hit for hit in hits if hit["confidence"] >= 0.5]
    ambiguous = uncertain_composition(image, hits, weak_count)
    confidence = min((hit["confidence"] for hit in hits), default=0.0)
    return {
        "ambiguous": ambiguous,
        "weak_count": weak_count,
        "count": len(hits) if hits else None,
        "confidence": confidence,
        "state": "detected" if hits else "unknown",
        "boxes": hits,
        "backend": backend,
    }


def uncertain_composition(image: Image.Image, hits: list[dict], weak: int) -> bool:
    if len(hits) != 2:
        if len(hits) != 1:
            return not hits
        box = hits[0]["box"]
        return weak > 0 or min(box[0], box[1], 1 - box[2], 1 - box[3]) < 0.015
    rgb = image.convert("RGB")
    boxes = [hit["box"] for hit in hits]
    patches = []
    for a, b, c, d in boxes:
        rect = (
            int(a * rgb.width),
            int(b * rgb.height),
            max(int(a * rgb.width) + 1, int(c * rgb.width)),
            max(int(b * rgb.height) + 1, int(d * rgb.height)),
        )
        patches.append(np.asarray(rgb.crop(rect).resize((32, 32)), dtype=float))
    difference = np.abs(patches[0] - patches[1][:, ::-1]).mean()
    if difference < 32:
        return True
    left, right = sorted(boxes, key=lambda box: box[0])
    if left[2] < right[0]:
        column = int((left[2] + right[0]) * rgb.width / 2)
        strip = np.asarray(rgb)[:, min(column, rgb.width - 1)]
        return float(strip.std(axis=0).mean()) < 7
    return False


def hog_boxes(image: Image.Image) -> list[list[float]]:
    hog = cv2.HOGDescriptor()
    hog.setSVMDetector(cv2.HOGDescriptor_getDefaultPeopleDetector())
    boxes, _ = hog.detectMultiScale(np.asarray(image.convert("RGB")), winStride=(8, 8), scale=1.05)
    return [
        [x / image.width, y / image.height, (x + w) / image.width, (y + h) / image.height]
        for x, y, w, h in boxes
    ]
