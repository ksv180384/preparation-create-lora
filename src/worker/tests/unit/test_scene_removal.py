import hashlib
import io
import json

import pytest
from PIL import Image, ImageChops, ImageDraw

from worker.errors import ModelFailure
from worker.integrations import comfy
from worker.stages import scene_removal


def store(path, image):
    image.save(path)
    return path.name, hashlib.sha256(path.read_bytes()).hexdigest()


def test_klein_receives_the_hole_and_only_generated_mask_pixels_enter_the_full_size_png(
    tmp_path, monkeypatch
):
    monkeypatch.setenv("ARTIFACTS_ROOT", str(tmp_path))
    monkeypatch.setenv("WORKFLOWS_ROOT", str(tmp_path))
    source = Image.new("RGBA", (529, 391), (13, 61, 93, 197))
    mask = Image.new("L", source.size)
    draw = ImageDraw.Draw(mask)
    draw.polygon([(3, 170), (70, 180), (15, 250)], fill=255)
    draw.point((306, 281), fill=255)
    source.paste((255, 0, 0, 255), mask=mask)
    inputs = {
        "seed": 71,
        "workflow_revision": comfy.KLEIN_WORKFLOW,
        "plan": {
            "kind": "scene_removal",
            "source": list(source.size),
            "crop_px": [0, 110, 371, 230],
            "canvas": [256, 160],
            "instruction": "Restore empty background.",
        },
    }
    inputs["source_key"], inputs["source_sha256"] = store(tmp_path / "source.png", source)
    inputs["mask_key"], inputs["mask_sha256"] = store(tmp_path / "mask.png", mask)
    raw = json.dumps({n: {"inputs": {}} for n in ("instruction", "trim", "noise")}).encode()
    (tmp_path / (comfy.KLEIN_WORKFLOW + ".json")).write_bytes(raw)
    inputs["workflow_hash"] = hashlib.sha256(raw).hexdigest()
    assert comfy.graph(inputs)["instruction"]["inputs"]["text"] == "Restore empty background."
    with Image.open(io.BytesIO(comfy.image_input(inputs))) as canvas:
        assert canvas.size == (256, 160)
        assert canvas.getpixel((14, 58))[3] == 0
        assert canvas.getpixel((211, 119))[3] == 0
        assert canvas.getpixel((240, 150))[3] == 255
        assert canvas.getchannel("R").getextrema()[1] < 100
    generated = Image.new("RGB", (256, 160), (108, 99, 18))
    generated.save(tmp_path / "comfy.png")
    scene_removal.compose(tmp_path / "comfy.png", tmp_path / "result.png", inputs)
    expected = source.copy()
    expected.paste((108, 99, 18, 255), mask=mask)
    with Image.open(tmp_path / "result.png") as result:
        assert result.size == source.size
        assert ImageChops.difference(result, expected).getbbox(alpha_only=False) is None
    for value in [0, 255]:
        inputs["mask_key"], inputs["mask_sha256"] = store(
            tmp_path / "mask.png", Image.new("L", source.size, value)
        )
        with pytest.raises(ModelFailure, match="REMOVAL_NEEDS_BACKGROUND"):
            comfy.image_input(inputs)
