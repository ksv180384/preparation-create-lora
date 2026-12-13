"""Write 24 deterministic encoded test images for the manual dataset browser check."""
import base64
import io
import json

from PIL import Image, ImageDraw

files = []
for index in range(24):
    width, height = (120 + index * 3, 100 + (index % 5) * 20)
    image = Image.new("RGB", (width, height), (31 + index, 80, 120))
    draw = ImageDraw.Draw(image)
    draw.rectangle((8 + index, 12, 72 + index, 87), fill=(200, 145, 30 + index))
    fmt, ext, mime = [
        ("JPEG", "jpg", "image/jpeg"),
        ("PNG", "png", "image/png"),
        ("WEBP", "webp", "image/webp"),
    ][index % 3]
    stream = io.BytesIO()
    image.save(stream, format=fmt)
    files.append({"name": f"frame-{index:02}.{ext}", "mimeType": mime,
                  "bytes": base64.b64encode(stream.getvalue()).decode("ascii")})
print(json.dumps(files))
