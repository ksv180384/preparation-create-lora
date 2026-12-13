from PIL import Image, ImageDraw

from worker.stages.analysis import quality
from worker.stages.people import detect


def test_blank_has_no_person_observation():
    result = detect(Image.new("RGB", (321, 193), "white"))
    assert result["count"] is None and result["state"] == "unknown"
    assert result["confidence"] == 0 and result["boxes"] == []


def test_flat_image_and_sharp_edge():
    image = Image.new("RGB", (240, 180), "white")
    flat = quality(image)
    ImageDraw.Draw(image).rectangle((90, 40, 130, 120), fill="black")
    edge = quality(image)
    assert flat["sharpness"] == 0 < edge["sharpness"]
    assert edge["dhash"] != flat["dhash"]
    assert (edge["width"], edge["height"]) == image.size
