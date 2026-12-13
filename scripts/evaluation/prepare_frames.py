"""Recreate licensed evaluation frames in a caller-supplied directory."""

import hashlib
import json
import sys
import urllib.request
from pathlib import Path

from PIL import Image, ImageDraw, ImageOps

root = Path(sys.argv[1])
sources = root / "sources"
images = root / "images"
sources.mkdir(parents=True, exist_ok=True)
images.mkdir(exist_ok=True)
metadata = json.loads(
    (Path(__file__).resolve().parents[2] / "docs/evaluation/sources.json").read_text()
)
frames = {}
for key, entry in metadata.items():
    path = sources / entry["file"]
    if not path.exists():
        with urllib.request.urlopen(entry["url"], timeout=120) as response:
            path.write_bytes(response.read())
    if hashlib.sha256(path.read_bytes()).hexdigest() != entry["sha256"]:
        raise ValueError(f"Unexpected source checksum: {key}")
    with Image.open(path) as original:
        image = original.convert("RGBA")
    image.thumbnail((448, 448), Image.Resampling.LANCZOS)
    frames[key] = image


def layout(name, layers, background=(209, 218, 227)):
    image = Image.new("RGB", (480, 480), background)
    for layer, xy in layers:
        image.paste(layer, xy, layer.getchannel("A"))
    image.save(images / (name + ".png"))


for key, frame in frames.items():
    layout(key, [(frame, ((480 - frame.width) // 2, (480 - frame.height) // 2))])
wiki = frames["wiki"]
small = wiki.resize((wiki.width // 2, wiki.height // 2))
layout("anime-pair", [(small, (65, 126)), (ImageOps.mirror(small), (257, 126))])
layout("anime-reflection", [(wiki, (-20, 16)), (ImageOps.mirror(wiki), (230, 16))])
layout("anime-edge", [(wiki, (-wiki.width // 3, 90))])
layout(
    "anime-occluded",
    [(wiki, (80, 16)), (Image.new("RGBA", (110, 240), (129, 118, 109, 255)), (175, 120))],
)
rig = frames["rig"]
layout(
    "render-pair",
    [(rig.resize((230, 260)), (1, 110)), (frames["cesium"].resize((230, 260)), (246, 110))],
)
layout("render-small", [(rig.resize((70, 83)), (342, 307))])
layout(
    "photo-portrait", [(frames["astronaut"].crop((102, 0, 295, 205)).resize((400, 420)), (40, 25))]
)
layout(
    "photo-collage",
    [
        (frames["astronaut"].resize((230, 230)), (6, 125)),
        (frames["camera"].resize((230, 230)), (244, 125)),
    ],
)
layout("model-full", [(frames["cesium"].resize((450, 450)), (15, 15))])
layout("mannequin-full", [(rig.resize((450, 450)), (15, 15))])
sheet = Image.new("RGB", (600, ((len(list(images.glob("*.png"))) + 3) // 4) * 171), "white")
draw = ImageDraw.Draw(sheet)
for i, path in enumerate(sorted(images.glob("*.png"))):
    x, y = (i % 4) * 150, (i // 4) * 171
    sheet.paste(Image.open(path).resize((150, 150)), (x, y))
    draw.text((x + 3, y + 151), path.stem, fill="black")
sheet.save(root / "contact.jpg")
