import hashlib

from PIL import Image

from worker.stages import result_qa
from worker.stages.outpaint import compose


def test_integrity_gate_and_semantic_signal(tmp_path, monkeypatch):
    monkeypatch.setenv("ARTIFACTS_ROOT", str(tmp_path))
    monkeypatch.setattr(
        result_qa,
        "detect",
        lambda *args, **kwargs: {"boxes": [{"box": [0.0, 0.2, 0.3, 0.8]}], "ambiguous": False},
    )
    source, mask, raw, result = [
        tmp_path / (name + ".png") for name in ("source", "mask", "raw", "result")
    ]
    Image.new("RGB", (8, 8), "blue").save(source)
    binary = Image.new("L", (8, 8))
    binary.paste(255, (2, 1, 6, 7))
    binary.save(mask)
    Image.new("RGB", (12, 8), "red").save(raw)
    inputs = {
        "plan": {
            "kind": "canvas",
            "source": [8, 8],
            "retained": [8, 8],
            "scale": 1,
            "offset": [2, 0],
            "canvas": [12, 8],
            "protected": [2, 1, 6, 7],
        },
        "source_key": source.name,
        "source_sha256": hashlib.sha256(source.read_bytes()).hexdigest(),
        "mask_key": mask.name,
        "mask_sha256": hashlib.sha256(mask.read_bytes()).hexdigest(),
    }
    compose(raw, result, inputs)
    qa = result_qa.inspect_result(result, inputs)
    assert all(qa["checks"].values())
    assert "PERSON_OR_BODY_IN_NEW_AREA" in qa["signals"]
    with Image.open(result) as image:
        pixels = image.copy()
    pixels.putpixel((3, 4), (1, 2, 3, 255))
    pixels.save(result)
    assert not result_qa.inspect_result(result, inputs)["checks"]["retained_pixels"]
    inputs["plan"]["protected"] = [3, 1, 6, 7]
    assert not result_qa.inspect_result(result, inputs)["checks"]["mask_coverage"]


def test_outpaint_uses_selected_source_window_and_leaves_only_padding_generated(
    tmp_path, monkeypatch
):
    monkeypatch.setenv("ARTIFACTS_ROOT", str(tmp_path))
    monkeypatch.setattr(
        result_qa, "detect", lambda *args, **kwargs: {"boxes": [], "ambiguous": False}
    )
    source, mask, raw, result = [
        tmp_path / (name + ".png") for name in ("source", "mask", "raw", "result")
    ]
    image = Image.new("RGBA", (16, 16))
    for y in range(16):
        for x in range(16):
            image.putpixel((x, y), (x * 15, y * 15, 20, 127))
    image.save(source)
    binary = Image.new("L", (16, 16))
    binary.paste(255, (2, 6, 6, 10))
    binary.save(mask)
    Image.new("RGB", (8, 8), "red").save(raw)
    inputs = {
        "source_key": source.name,
        "source_sha256": hashlib.sha256(source.read_bytes()).hexdigest(),
        "mask_key": mask.name,
        "mask_sha256": hashlib.sha256(mask.read_bytes()).hexdigest(),
        "plan": {
            "kind": "canvas",
            "source": [16, 16],
            "frame_rect": [-4, 4, 16, 16],
            "crop_px": [0, 4, 12, 12],
            "scale": 0.5,
            "retained": [6, 6],
            "offset": [2, 0],
            "canvas": [8, 8],
            "protected": [1, 5, 7, 11],
        },
    }
    compose(raw, result, inputs)
    with Image.open(result) as actual:
        assert (
            actual.crop((2, 0, 8, 6)).tobytes()
            == image.crop((0, 4, 12, 16)).resize((6, 6), Image.Resampling.LANCZOS).tobytes()
        )
        assert actual.getpixel((1, 2))[3] == actual.getpixel((7, 7))[3] == 255
    assert all(result_qa.inspect_result(result, inputs)["checks"].values())
    inputs["plan"]["protected"] = [1, 3, 7, 11]
    assert not result_qa.inspect_result(result, inputs)["checks"]["mask_coverage"]
