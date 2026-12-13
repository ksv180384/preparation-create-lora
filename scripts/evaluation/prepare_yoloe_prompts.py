"""Build the offline YOLOE visual classes from the three.js r180 example screenshots."""

import argparse
import hashlib
from pathlib import Path

import numpy as np
from PIL import Image
import torch
from ultralytics import YOLOE
from ultralytics.models.yolo.yoloe import YOLOEVPSegPredictor

REFERENCES = [
    (
        "webgl_animation_skinning_morph.jpg",
        "6c6b5b01d3ee57122f9ead0526c6506a413f37974523a7281603f6c17208be67",
        [165, 60, 249, 181],
    ),
    (
        "webgl_animation_skinning_blending.jpg",
        "dc6ede37e6008adb5efe0a11d5bad95332a670e3403f324d979c456110084713",
        [168, 50, 231, 216],
    ),
    (
        "webgl_animation_skinning_additive_blending.jpg",
        "1caf33040275310ec433555d28f56621cf49da37375931b2eb56ae28825d9a97",
        [175, 50, 227, 216],
    ),
]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("references", type=Path)
    parser.add_argument("weights", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    if (
        hashlib.sha256(args.weights.read_bytes()).hexdigest()
        != "585f5ec9028fd358035da8d860c27c56be285a795cba2076fba536a4391c2c83"
    ):
        parser.error("Unexpected YOLOE checkpoint")
    embeddings = []
    torch.set_num_threads(2)
    for name, digest, box in REFERENCES:
        path = args.references / name
        if hashlib.sha256(path.read_bytes()).hexdigest() != digest:
            parser.error(f"Unexpected reference: {name}")
        model = YOLOE(str(args.weights))
        with Image.open(path) as image:
            model.predict(
                image,
                refer_image=image,
                predictor=YOLOEVPSegPredictor,
                visual_prompts={"bboxes": np.array([box]), "cls": np.array([0])},
                imgsz=640,
                device="cpu",
                save=False,
                verbose=False,
            )
        embeddings.append(model.model.pe.detach().cpu().numpy())
    np.save(args.output, np.concatenate(embeddings, axis=1), allow_pickle=False)


if __name__ == "__main__":
    main()
