import base64
import hashlib
import io
import os
from pathlib import Path
from uuid import UUID

from PIL import Image


def image_url(inputs: dict) -> str:
    key = inputs["storage_key"]
    if key != str(UUID(inputs["artifact_id"])) + "/result.png":
        raise ValueError("Invalid artifact key")
    path = Path(os.getenv("ARTIFACTS_ROOT", "/studio/artifacts")) / key
    with path.open("rb") as stream:
        if hashlib.file_digest(stream, "sha256").hexdigest() != inputs["image_sha256"]:
            raise ValueError("Changed final frame")
        stream.seek(0)
        with Image.open(stream, formats=["PNG"]) as image:
            frame = inputs.get("frame_crop")
            if frame:
                if tuple(frame["source"]) != image.size:
                    raise ValueError("Frame dimensions changed")
                x, y, width, height = frame["rect"]
                tw, th = frame["target"]
                left, top = max(x, 0), max(y, 0)
                right, bottom = min(x + width, image.width), min(y + height, image.height)
                if right <= left or bottom <= top or min(tw, th) <= 0 or tw * height != th * width:
                    raise ValueError("Invalid caption frame")
                image = image.crop((left, top, right, bottom))
                scale = min(1.0, tw / width, 1024 / max(image.size))
                size = tuple(max(1, round(length * scale)) for length in image.size)
                image = image.resize(size, Image.Resampling.LANCZOS)
            else:
                image.thumbnail((1024, 1024), Image.Resampling.LANCZOS)
            encoded = io.BytesIO()
            image.save(encoded, "PNG")
    return "data:image/png;base64," + base64.b64encode(encoded.getvalue()).decode("ascii")
