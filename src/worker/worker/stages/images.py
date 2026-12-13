import hashlib
import io
import os
import re
from pathlib import Path
from threading import Event
from uuid import UUID

from PIL import Image, ImageCms, ImageOps

from worker.stages.geometry import transform_image

MAX_PIXELS = 50_000_000


def srgb(image: Image.Image) -> tuple[Image.Image, str | None]:
    alpha = image.convert("RGBA").getchannel("A") if image.has_transparency_data else None
    profile = image.info.get("icc_profile")
    if image.mode.startswith("I;16"):
        image = image.convert("I").point(lambda value: value * (1 / 257)).convert("L")
    base = image if image.mode in ("L", "RGB", "CMYK", "LAB") else image.convert("RGB")
    warning = None
    if profile:
        try:
            source = ImageCms.ImageCmsProfile(io.BytesIO(profile))
            result = ImageCms.profileToProfile(
                base, source, ImageCms.createProfile("sRGB"), outputMode="RGB"
            )
        except (OSError, ValueError, ImageCms.PyCMSError):
            result = base.convert("RGB")
            warning = "INVALID_ICC"
    else:
        result = base.convert("RGB")
    if alpha is not None:
        result.putalpha(alpha)
    result.info.clear()
    return result, warning


def prepare_image(attempt: dict, lost: Event, root: Path) -> dict:
    digest = attempt["inputs"]["source_sha256"]
    if not re.fullmatch(r"[a-f0-9]{64}", digest):
        raise ValueError("Invalid source key")
    source = Path(os.getenv("ORIGINALS_ROOT", "/studio/originals")) / digest[:2] / digest
    directory = root / str(UUID(attempt["attempt_id"]))
    directory.mkdir(mode=0o700, exist_ok=True)
    target = directory / "result.png"
    with source.open("rb") as stream:
        if hashlib.file_digest(stream, "sha256").hexdigest() != digest:
            raise ValueError("Source checksum changed")
        stream.seek(0)
        with Image.open(stream, formats=["PNG", "JPEG", "WEBP"]) as original:
            if (
                original.width * original.height > MAX_PIXELS
                or getattr(original, "n_frames", 1) != 1
            ):
                raise ValueError("Unsupported image dimensions or animation")
            image, warning = srgb(ImageOps.exif_transpose(original))
    if lost.is_set():
        raise InterruptedError
    if attempt["stage"] == "thumbnail":
        image.thumbnail((384, 384), Image.Resampling.LANCZOS)
    if attempt["stage"] == "transform":
        image = transform_image(image, attempt["inputs"]["transform"])
    with target.open("xb") as output:
        image.save(output, "PNG", compress_level=4)
    with target.open("rb") as output:
        result = {
            "filename": target.name,
            "bytes": target.stat().st_size,
            "sha256": hashlib.file_digest(output, "sha256").hexdigest(),
        }
    if warning:
        result["warning"] = warning
    return result
