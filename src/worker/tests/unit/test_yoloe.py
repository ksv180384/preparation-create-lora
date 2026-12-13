from PIL import Image

from worker.stages.yoloe import Instance, decision, render_mask


def test_low_confidence_is_reviewable_and_empty_is_unknown():
    image = Image.new("RGB", (20, 20))
    instance = Instance([0.1, 0.2, 0.4, 0.8], 0.14, Image.new("L", (3, 5), 255), (1, 2))
    result = decision(image, [instance], "cuda")
    assert result["count"] == 1 and result["ambiguous"]
    assert decision(image, [], "cpu")["count"] is None


def test_mask_preserves_holes_and_coordinates_at_original_size():
    patch = Image.new("L", (3, 3), 255)
    patch.putpixel((1, 1), 0)
    instance = Instance([0.1, 0.2, 0.4, 0.5], 0.6, patch, (1, 2))
    mask = render_mask(instance, (10, 10), (40, 30))
    assert mask.getbbox() == (4, 6, 16, 15)
    assert mask.getpixel((9, 10)) == 0
    assert set(mask.tobytes()) == {0, 255}
