"""Condition a masked edit on the surrounding scene and composite it at source resolution."""

from pathlib import Path

import cv2
import numpy as np
from PIL import Image, ImageChops, ImageStat

from worker.errors import ModelFailure
from worker.stages.outpaint import pinned_image, source_box


def selection(inputs: dict) -> Image.Image:
    box = source_box(inputs["plan"])
    with pinned_image(inputs, "mask") as stored:
        mask = stored.convert("L")
    bounds = mask.getbbox()
    if not bounds or mask.getextrema() != (0, 255):
        raise ModelFailure("REMOVAL_NEEDS_BACKGROUND")
    if bounds[0] < box[0] or bounds[1] < box[1] or bounds[2] > box[2] or bounds[3] > box[3]:
        raise ModelFailure("PLAN_CHANGED")
    return mask.crop(box)


def conditioning(inputs: dict) -> Image.Image:
    plan = inputs["plan"]
    size = tuple(plan["canvas"])
    mask = selection(inputs)
    with pinned_image(inputs, "source") as source:
        rgba = source.crop(source_box(plan)).convert("RGBA")
    rgb = Image.new("RGB", rgba.size, (127, 127, 127))
    rgb.paste(rgba, mask=rgba.getchannel("A"))
    # Remove the subject before resampling so its colours cannot leak into the reference latent.
    visible = ImageChops.invert(mask)
    fill = tuple(round(v) for v in ImageStat.Stat(rgb, visible).mean)
    rgb.paste(fill, (0, 0, *rgb.size), mask)
    canvas = rgb.resize(size, Image.Resampling.LANCZOS)
    # Keep narrow strokes when shrinking a large image. Give diffusion a latent cell of context.
    coverage = np.asarray(mask.convert("F").resize(size, Image.Resampling.BOX))
    noise = cv2.dilate(np.uint8(coverage > 0) * 255, np.ones((17, 17), np.uint8))
    canvas.putalpha(Image.fromarray(255 - noise))
    return canvas


def compose(raw: Path, destination: Path, inputs: dict) -> None:
    plan = inputs["plan"]
    mask = selection(inputs)
    with Image.open(raw, formats=["PNG"]) as generated:
        if list(generated.size) != plan["canvas"]:
            raise ModelFailure("COMFY_OUTPUT_SIZE")
        patch = generated.convert("RGB").resize(mask.size, Image.Resampling.LANCZOS)
    with pinned_image(inputs, "source") as source:
        result = source.convert("RGBA")
    result.paste(patch, tuple(plan["crop_px"][:2]), mask)
    with destination.open("xb") as target:
        result.save(target, "PNG")
