"""Run the deployed YOLOE pipeline on the annotated control corpus."""

import argparse
import json
import sys
import time
from pathlib import Path
from threading import Event

import numpy as np
from PIL import Image
import torch

repo = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(repo / "src/worker"))
from worker.stages.yoloe import ALGORITHM, decision, infer, overlap, render_mask


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("corpus", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    annotations = repo / "docs/evaluation"
    labels = json.loads((annotations / "cv-labels.json").read_text())
    truth = json.loads((annotations / "person-boxes.json").read_text())
    silhouettes = json.loads((annotations / "silhouette-points.json").read_text())
    rows = []
    for label in labels:
        name = label["id"]
        with Image.open(args.corpus / "images" / (name + ".png")) as image:
            if torch.cuda.is_available():
                torch.cuda.reset_peak_memory_stats()
            start = time.perf_counter()
            instances, backend, size = infer(image, Event())
            result = decision(image, instances, backend)
            elapsed = round((time.perf_counter() - start) * 1000)
            unmatched = list(truth[name])
            false = 0
            union = np.zeros((image.height, image.width), dtype=bool)
            for hit in instances:
                best = max(unmatched, key=lambda b: overlap(hit.box, b), default=None)
                if best and overlap(hit.box, best) >= 0.35:
                    unmatched.remove(best)
                else:
                    false += 1
                union |= np.asarray(render_mask(hit, size, image.size)) != 0
            scores = {
                part: [
                    sum(int(union[y, x]) == (part != "background") for x, y in points),
                    len(points),
                ]
                for part, points in silhouettes.get(name, {}).items()
                if part != "domain" and points
            }
            row = {
                "id": name,
                "domain": label["domain"],
                "truth": len(truth[name]),
                "result": result,
                "missed": len(unmatched),
                "false": false,
                "mask_points": scores,
                "ms": elapsed,
                "peak_cuda_mib": round(torch.cuda.max_memory_reserved() / 2**20)
                if backend == "cuda"
                else None,
            }
            rows.append(row)
            print(name, len(instances), len(unmatched), false, elapsed, flush=True)
    args.output.write_text(
        json.dumps(
            {
                "algorithm": ALGORITHM,
                "torch": torch.__version__,
                "device": torch.cuda.get_device_name() if torch.cuda.is_available() else "cpu",
                "rows": rows,
            },
            indent=2,
        )
        + "\n"
    )


if __name__ == "__main__":
    main()
