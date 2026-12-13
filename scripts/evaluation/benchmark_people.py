"""Compare person counts on the licensed control set."""

import json
import sys
import time
from pathlib import Path

from PIL import Image

repo = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(repo / "src/worker"))
from worker.stages.people import detect, hog_boxes

root = Path(sys.argv[1])
labels = json.loads((repo / "docs/evaluation/cv-labels.json").read_text())
truth = json.loads((repo / "docs/evaluation/person-boxes.json").read_text())


def errors(reference, prediction):
    def iou(a, b):
        area = lambda v: (v[2] - v[0]) * (v[3] - v[1])
        overlap = max(0, min(a[2], b[2]) - max(a[0], b[0])) * max(
            0, min(a[3], b[3]) - max(a[1], b[1])
        )
        return overlap / (area(a) + area(b) - overlap) if overlap else 0

    unmatched = set(range(len(reference)))
    successes = 0
    for box in prediction:
        if not unmatched:
            break
        score, index = max((iou(reference[i], box), i) for i in unmatched)
        if score >= 0.35:
            unmatched.remove(index)
            successes += 1
    return {"missed": len(unmatched), "false": len(prediction) - successes}


rows = []
for label in labels:
    with Image.open(root / "images" / (label["id"] + ".png")) as im:
        started = time.perf_counter()
        result = detect(im)
        nano_ms = round(1000 * (time.perf_counter() - started), 1)
        started = time.perf_counter()
        hog = hog_boxes(im)
        hog_ms = round(1000 * (time.perf_counter() - started), 1)
        rows.append(
            {
                "id": label["id"],
                "domain": label["domain"],
                "truth": label["visible_figures"],
                "nanodet": result,
                "hog": hog,
                "errors": {
                    "nanodet": errors(truth[label["id"]], [b["box"] for b in result["boxes"]]),
                    "hog": errors(truth[label["id"]], hog),
                },
                "nanodet_ms": nano_ms,
                "hog_ms": hog_ms,
            }
        )
(root / "people.json").write_text(json.dumps(rows, indent=2) + "\n")
for domain in sorted({r["domain"] for r in rows}):
    group = [r for r in rows if r["domain"] == domain]
    for name in ("nanodet", "hog"):
        print(
            domain,
            name,
            len(group),
            sum(r["errors"][name]["missed"] for r in group),
            sum(r["errors"][name]["false"] for r in group),
        )
