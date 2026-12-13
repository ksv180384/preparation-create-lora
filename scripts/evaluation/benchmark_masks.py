"""Compare visible-silhouette proposals on annotated foreground and background pixels."""

import hashlib
import json
import sys
import urllib.request
from pathlib import Path

import cv2
import numpy as np
from PIL import Image

repo = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(repo / "src/worker"))
from worker.stages.people import detect

MODEL_URL = "https://huggingface.co/opencv/human_segmentation_pphumanseg/resolve/e876e63603f6c65c1a22576bfd5fc7c07ecf9eb9/human_segmentation_pphumanseg_2023mar.onnx"
CHECKSUM = "552d8a984054e59b5d773d24b9b12022b22046ceb2bbc4c9aaeaceb36a9ddf24"
root = Path(sys.argv[1])
model = root / "pphumanseg.onnx"
if not model.exists():
    with urllib.request.urlopen(MODEL_URL, timeout=180) as response:
        model.write_bytes(response.read())
if hashlib.sha256(model.read_bytes()).hexdigest() != CHECKSUM:
    raise ValueError("Invalid segmentation model checksum")
net = cv2.dnn.readNetFromONNX(str(model))
cv2.setRNGSeed(11)


def human_seg(rgb):
    net.setInput(cv2.dnn.blobFromImage(rgb, 1 / 127.5, (192, 192), (127.5, 127.5, 127.5)))
    planes = net.forward()[0].transpose(1, 2, 0)
    return cv2.resize(planes, (rgb.shape[1], rgb.shape[0])).argmax(axis=2).astype(np.uint8)


def grabcut(rgb, boxes):
    h, w = rgb.shape[:2]
    region = (2, 2, w - 4, h - 4)
    if len(boxes) == 1:
        a, b, c, d = boxes[0]["box"]
        x = max(1, int((a - 0.08) * w))
        y = max(1, int((b - 0.08) * h))
        region = (x, y, min(w - 1, int((c + 0.08) * w)) - x, min(h - 1, int((d + 0.08) * h)) - y)
    mask = np.zeros((h, w), np.uint8)
    cv2.grabCut(rgb, mask, region, np.zeros((1, 65)), np.zeros((1, 65)), 4, cv2.GC_INIT_WITH_RECT)
    return (mask % 2).astype(np.uint8)


labels = json.loads((repo / "docs/evaluation/silhouette-points.json").read_text())
out = root / "masks"
out.mkdir(exist_ok=True)
report = []
for name, annotation in labels.items():
    with Image.open(root / "images" / (name + ".png")) as image:
        rgb = np.array(image.convert("RGB"))
        boxes = detect(image)["boxes"]
    for method, mask in [("PP-HumanSeg", human_seg(rgb)), ("GrabCut", grabcut(rgb, boxes))]:
        scores = {}
        for part, points in annotation.items():
            if part == "domain" or not points:
                continue
            scores[part] = [
                sum(int(mask[y, x]) == (0 if part == "background" else 1) for x, y in points),
                len(points),
            ]
        area = float(mask.mean())
        reason = (
            "empty"
            if area == 0
            else "missed_landmark"
            if any(n < t for k, (n, t) in scores.items() if k != "background")
            else "background_leak"
            if scores["background"][0] != scores["background"][1]
            else "requires_outline_confirmation"
        )
        report.append(
            {
                "id": name,
                "domain": annotation["domain"],
                "method": method,
                "scores": scores,
                "area": round(area, 6),
                "state": "needs_review",
                "reason": reason,
            }
        )
        Image.fromarray(mask * 255).save(out / (name + "-" + method + ".png"))
(root / "masks.json").write_text(json.dumps(report, indent=2) + "\n")
for domain in ("anime", "photo", "3d"):
    for method in ("PP-HumanSeg", "GrabCut"):
        group = [r for r in report if r["domain"] == domain and r["method"] == method]
        fg = [s for r in group for k, s in r["scores"].items() if k != "background"]
        bg = [r["scores"]["background"] for r in group]
        print(
            domain,
            method,
            "foreground",
            sum(s[0] for s in fg),
            sum(s[1] for s in fg),
            "background",
            sum(s[0] for s in bg),
            sum(s[1] for s in bg),
        )
