import pytest
from PIL import Image

from worker.stages.geometry import transform_image


def test_crop_fit_without_upscaling():
    source = Image.new("RGBA", (80, 40))
    assert transform_image(source, {"crop": [0.25, 0, 0.5, 1], "max_edge": 100}).size == (40, 40)
    assert transform_image(source, {"max_edge": 20}).size == (20, 10)
    with pytest.raises(ValueError):
        transform_image(source, {"crop": [0.8, 0, 0.5, 1]})
