"""Evaluate the decoded PNG against the pinned source, mask and geometry."""

import hashlib
import os
from pathlib import Path

from PIL import Image

from worker.stages.outpaint import retained_reference, source_box
from worker.stages.people import detect


def protected_mask(inputs: dict) -> bool:
    root = Path(os.getenv("ARTIFACTS_ROOT", "/studio/artifacts")).resolve()
    path = (root / inputs["mask_key"]).resolve()
    plan = inputs["plan"]
    if not path.is_relative_to(root):
        return False
    with path.open("rb") as stream:
        if hashlib.file_digest(stream, "sha256").hexdigest() != inputs["mask_sha256"]:
            return False
        stream.seek(0)
        with Image.open(stream, formats=["PNG"]) as image:
            mask = image.convert("L")
    bounds = mask.getbbox()
    colors = mask.getcolors(2)
    if (
        not bounds
        or list(mask.size) != plan["source"]
        or not colors
        or any(value not in {0, 255} for _, value in colors)
    ):
        return False
    left, top, right, bottom = plan["protected"]
    x0, y0, x1, y1 = source_box(plan)
    return (
        x0 <= left <= bounds[0]
        and y0 <= top <= bounds[1]
        and x1 >= right >= bounds[2]
        and y1 >= bottom >= bounds[3]
        and mask.crop((x0, y0, x1, y1))
        .resize(tuple(plan["retained"]), Image.Resampling.NEAREST)
        .getbbox()
        is not None
    )


def inspect_result(path: Path, inputs: dict) -> dict:
    plan = inputs["plan"]
    reference = retained_reference(inputs)
    left, top = plan["offset"]
    right, bottom = left + reference.width, top + reference.height
    with Image.open(path, formats=["PNG"]) as decoded:
        image = decoded.convert("RGBA")
    x0, y0, x1, y1 = source_box(plan)
    checks = {
        "canvas": list(image.size) == plan["canvas"],
        "retained_pixels": image.crop((left, top, right, bottom)).tobytes() == reference.tobytes(),
        "mask_coverage": protected_mask(inputs),
        "scale": all(
            abs(a - b * plan["scale"]) <= 0.500001
            for a, b in zip(reference.size, (x1 - x0, y1 - y0), strict=True)
        ),
    }
    risks = ["MANUAL_BODY_AND_BACKGROUND_REVIEW"]
    if all(checks.values()):
        try:
            detection = detect(image, cpu_only=True)
            for hit in detection["boxes"]:
                x0, y0, x1, y1 = hit["box"]
                if (
                    x0 * image.width < left
                    or y0 * image.height < top
                    or x1 * image.width > right
                    or y1 * image.height > bottom
                ):
                    risks.append("PERSON_OR_BODY_IN_NEW_AREA")
                    break
            if detection["ambiguous"] or not detection["boxes"]:
                risks.append("DETECTOR_UNCERTAIN")
        except (ValueError, OSError):
            risks.append("DETECTOR_UNAVAILABLE")
    with path.open("rb") as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    return {"algorithm": "result-qa-v1", "sha256": digest, "checks": checks, "signals": risks}
