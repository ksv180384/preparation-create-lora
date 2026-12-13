"""Restore the complete reference rectangle after diffusion, including alpha."""

import hashlib
import os
from contextlib import contextmanager
from pathlib import Path

import numpy as np
from PIL import Image
from PIL import __version__ as pillow_version

from worker.errors import ModelFailure

SEAM_WIDTH = 16


def edge_coordinates(
    size: tuple[int, int], reference: Image.Image, offset: tuple[int, int]
) -> tuple[np.ndarray, np.ndarray, np.ndarray]:
    """Nearest retained column/row and Euclidean distance, in canvas coordinates."""
    left, top = offset
    x = np.arange(size[0])
    y = np.arange(size[1])
    edge_x = x.clip(left, left + reference.width - 1)
    edge_y = y.clip(top, top + reference.height - 1)
    distance = np.hypot(x - edge_x, (y - edge_y)[:, None], dtype=np.float32)
    return edge_x, edge_y, distance


def conditioning_canvas(
    reference: Image.Image, size: tuple[int, int], offset: tuple[int, int]
) -> Image.Image:
    """Give the VAE local background colour on both sides of the binary noise mask."""
    left, top = offset
    matte = Image.new("RGB", reference.size, (127, 127, 127))
    matte.paste(reference, mask=reference.getchannel("A"))
    edge_x, edge_y, distance = edge_coordinates(size, reference, offset)
    extended = np.asarray(matte)[(edge_y - top)[:, None], edge_x - left]
    # Fade to the blank canvas so distinct edge features do not stretch across wide margins.
    weight = (1 - (distance / (3 * SEAM_WIDTH)).clip(0, 1))[:, :, None]
    rgb = np.rint(127 + (extended.astype(np.float32) - 127) * weight).astype(np.uint8)
    canvas = Image.fromarray(rgb)
    canvas.putalpha(Image.fromarray((distance == 0).astype(np.uint8) * 255))
    return canvas


def blend_background(
    generated: Image.Image, reference: Image.Image, offset: tuple[int, int]
) -> Image.Image:
    """Bridge the decoder's narrow rim from the source edge to clean exterior samples."""
    left, top = offset
    edge_x, edge_y, distance = edge_coordinates(generated.size, reference, offset)
    y, x = np.nonzero((distance > 0) & (distance < SEAM_WIDTH))
    pixels = np.array(generated)
    nearest_x, nearest_y = edge_x[x], edge_y[y]
    radius = distance[y, x]
    # Skip the first half latent cell at the seam. The displacement fades to zero
    # within one cell, so both the texture and its scale meet the untouched background.
    sample_radius = radius + (SEAM_WIDTH / 2) * (1 - radius / SEAM_WIDTH) ** 2
    dx = np.rint((x - nearest_x) * sample_radius / radius).astype(int)
    dy = np.rint((y - nearest_y) * sample_radius / radius).astype(int)
    sample_x = (nearest_x + dx).clip(0, generated.width - 1)
    sample_y = (nearest_y + dy).clip(0, generated.height - 1)
    outer = pixels[sample_y, sample_x, :3]
    edge = np.asarray(reference)[nearest_y - top, nearest_x - left].astype(np.float32)
    fraction = (radius / np.hypot(dx, dy))[:, None]
    bridge = edge[:, :3] * (1 - fraction) + outer * fraction
    # Transparent source pixels have no visible colour to extend into the background.
    original = pixels[y, x, :3]
    pixels[y, x, :3] = np.rint(original + (bridge - original) * (edge[:, 3:] / 255))
    result = Image.fromarray(pixels)
    result.paste(reference, offset)
    return result


def source_box(plan: dict) -> tuple[int, int, int, int]:
    sw, sh = plan["source"]
    x, y, w, h = plan.get("crop_px", (0, 0, sw, sh))
    if min(x, y) < 0 or min(w, h) < 1 or x + w > sw or y + h > sh:
        raise ModelFailure("INVALID_RETAINED_RECT")
    return x, y, x + w, y + h


@contextmanager
def pinned_image(inputs: dict, key: str):
    root = Path(os.getenv("ARTIFACTS_ROOT", "/studio/artifacts")).resolve()
    path = (root / inputs[key + "_key"]).resolve()
    if not path.is_relative_to(root):
        raise ModelFailure("INVALID_SOURCE")
    with path.open("rb") as stream:
        if hashlib.file_digest(stream, "sha256").hexdigest() != inputs[key + "_sha256"]:
            raise ModelFailure("INVALID_SOURCE")
        stream.seek(0)
        with Image.open(stream, formats=["PNG"]) as image:
            if list(image.size) != inputs["plan"]["source"]:
                raise ModelFailure("PLAN_CHANGED")
            yield image


def retained_reference(inputs: dict) -> Image.Image:
    plan = inputs["plan"]
    if plan["kind"] != "canvas":
        raise ModelFailure("PLAN_CHANGED")
    with pinned_image(inputs, "source") as source:
        rgba = source.crop(source_box(plan)).convert("RGBA")
    size = tuple(plan["retained"])
    x, y = plan["offset"]
    width, height = plan["canvas"]
    if min(size) < 1 or min(x, y) < 0 or x + size[0] > width or y + size[1] > height:
        raise ModelFailure("INVALID_RETAINED_RECT")
    return rgba if rgba.size == size else rgba.resize(size, Image.Resampling.LANCZOS)


def compose(raw: Path, destination: Path, inputs: dict) -> dict:
    plan = inputs["plan"]
    reference = retained_reference(inputs)
    with Image.open(raw, formats=["PNG"]) as generated:
        if list(generated.size) != plan["canvas"]:
            raise ModelFailure("COMFY_OUTPUT_SIZE")
        result = blend_background(generated.convert("RGBA"), reference, tuple(plan["offset"]))
    with destination.open("xb") as target:
        result.save(target, "PNG")
    return {
        "algorithm": "retained-rgba-v2",
        "resampler": "Pillow " + pillow_version + " LANCZOS",
        "reference_sha256": hashlib.sha256(reference.tobytes()).hexdigest(),
        "source_sha256": inputs["source_sha256"],
        "crop_px": plan.get("crop_px", [0, 0, *plan["source"]]),
        "offset": plan["offset"],
        "retained": plan["retained"],
        "scale": plan["scale"],
    }
