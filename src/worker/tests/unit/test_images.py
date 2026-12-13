import hashlib
from threading import Event
from uuid import uuid4

import pytest
from PIL import Image, ImageCms

from worker.stages.images import prepare_image


@pytest.mark.parametrize("kind", ["JPEG", "PNG", "WEBP"])
def test_normalized_and_thumbnail_keep_source(tmp_path, monkeypatch, kind):
    image = Image.new(
        "RGB" if kind == "JPEG" else "RGBA",
        (600, 150),
        (155, 85, 40) if kind == "JPEG" else (155, 85, 40, 63),
    )
    source = tmp_path / "test"
    exif = Image.Exif()
    exif[274] = 6
    profile = ImageCms.ImageCmsProfile(ImageCms.createProfile("sRGB")).tobytes()
    image.save(source, kind, exif=exif, icc_profile=profile)
    digest = hashlib.sha256(source.read_bytes()).hexdigest()
    original = tmp_path / digest[:2] / digest
    original.parent.mkdir()
    source.rename(original)
    monkeypatch.setenv("ORIGINALS_ROOT", str(tmp_path))
    for stage, dimensions in [("normalize", (150, 600)), ("thumbnail", (96, 384))]:
        a = {"attempt_id": str(uuid4()), "inputs": {"source_sha256": digest}, "stage": stage}
        result = prepare_image(a, Event(), tmp_path)
        with Image.open(tmp_path / a["attempt_id"] / result["filename"]) as derived:
            assert derived.size == dimensions
            assert not derived.getexif()
            if kind != "JPEG":
                assert derived.getpixel((40, 40))[3] == 63
            assert abs(derived.getpixel((40, 40))[0] - 155) < 8
        assert hashlib.sha256(original.read_bytes()).hexdigest() == digest


def test_icc_conversion_and_invalid_profile_are_explicit():
    from worker.stages.images import srgb

    rgb = Image.new("RGB", (4, 4), (70, 130, 180))
    lab_profile = ImageCms.createProfile("LAB")
    lab = ImageCms.profileToProfile(
        rgb, ImageCms.createProfile("sRGB"), lab_profile, outputMode="LAB"
    )
    lab.info["icc_profile"] = ImageCms.ImageCmsProfile(lab_profile).tobytes()
    converted, warning = srgb(lab)
    assert warning is None
    assert (
        max(
            abs(a - b)
            for a, b in zip(converted.getpixel((0, 0)), rgb.getpixel((0, 0)), strict=True)
        )
        <= 3
    )
    rgb.info["icc_profile"] = b"broken"
    converted, warning = srgb(rgb)
    assert warning == "INVALID_ICC"
    assert converted.getpixel((0, 0)) == rgb.getpixel((0, 0))
