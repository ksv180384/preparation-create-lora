from PIL import Image


def transform_image(image: Image.Image, spec: dict) -> Image.Image:
    crop = spec.get("crop")
    if crop is not None:
        x, y, width, height = crop
        if not (0 <= x < x + width <= 1.000000001 and 0 <= y < y + height <= 1.000000001):
            raise ValueError("Invalid crop")
        left = min(round(x * image.width), image.width - 1)
        top = min(round(y * image.height), image.height - 1)
        right = min(image.width, max(left + 1, round((x + width) * image.width)))
        bottom = min(image.height, max(top + 1, round((y + height) * image.height)))
        image = image.crop((left, top, right, bottom))
    if limit := spec.get("max_edge"):
        image.thumbnail((limit, limit), Image.Resampling.LANCZOS)
    return image
