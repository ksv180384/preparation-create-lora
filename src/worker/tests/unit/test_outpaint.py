import hashlib

import numpy as np
import pytest
from PIL import Image, ImageDraw

from worker.stages.outpaint import blend_background, compose


@pytest.mark.parametrize("retained", [(8, 8), (4, 4)])
def test_composition_restores_every_retained_channel(tmp_path, monkeypatch, retained):
    monkeypatch.setenv("ARTIFACTS_ROOT", str(tmp_path))
    source = Image.new("RGBA", (8, 8), (10, 32, 90, 120))
    source.putpixel((3, 5), (1, 200, 8, 255))
    path = tmp_path / "source.png"
    source.save(path)
    raw = tmp_path / "generated.png"
    Image.new("RGB", (32, 8), "red").save(raw)
    plan = {
        "source": [8, 8],
        "canvas": [32, 8],
        "offset": [2, 0],
        "retained": list(retained),
        "scale": retained[0] / 8,
        "kind": "canvas",
    }
    inputs = {
        "plan": plan,
        "source_key": path.name,
        "source_sha256": hashlib.sha256(path.read_bytes()).hexdigest(),
    }
    dest = tmp_path / "result.png"
    info = compose(raw, dest, inputs)
    with Image.open(dest) as image:
        expected = source.resize(retained, Image.Resampling.LANCZOS)
        assert image.crop((2, 0, 2 + retained[0], retained[1])).tobytes() == expected.tobytes()
        assert image.getpixel((31, 7)) == (255, 0, 0, 255)
        assert info["reference_sha256"] == hashlib.sha256(expected.tobytes()).hexdigest()


def test_decoder_rim_is_removed_on_a_sloping_background_including_corners():
    y, x = np.indices((96, 128))
    scene = np.stack((x, y, x + y, np.full_like(x, 255)), axis=-1).astype(np.uint8)
    clean = Image.fromarray(scene)
    reference = clean.crop((25, 30, 95, 70))
    raw = clean.copy()
    ImageDraw.Draw(raw).rectangle((20, 25, 99, 74), outline="white", width=5)

    result = np.asarray(blend_background(raw, reference, (25, 30)))

    assert np.abs(result.astype(int) - scene).max() <= 1
    assert np.array_equal(result[30:70, 25:95], reference)


def test_transparent_source_edge_does_not_colour_a_one_pixel_margin():
    raw = Image.new("RGBA", (9, 8), (140, 80, 90, 200))
    reference = Image.new("RGBA", (8, 8), (0, 255, 0, 0))

    result = blend_background(raw, reference, (1, 0))

    assert result.crop((0, 0, 1, 8)).tobytes() == raw.crop((0, 0, 1, 8)).tobytes()
    assert result.crop((1, 0, 9, 8)).tobytes() == reference.tobytes()
