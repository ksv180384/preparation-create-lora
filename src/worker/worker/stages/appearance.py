"""Spatial colour and oriented gradient embeddings for appearance review."""

import cv2
import numpy as np
from PIL import Image


def descriptor(rgb: np.ndarray) -> list[float]:
    pixels = cv2.resize(rgb, (96, 96), interpolation=cv2.INTER_AREA)
    hsv = cv2.cvtColor(pixels, cv2.COLOR_RGB2HSV)
    gray = cv2.cvtColor(pixels, cv2.COLOR_RGB2GRAY).astype(np.float32)
    dx = cv2.Sobel(gray, cv2.CV_32F, 1, 0)
    dy = cv2.Sobel(gray, cv2.CV_32F, 0, 1)
    strength, angle = cv2.cartToPolar(dx, dy, angleInDegrees=True)
    values = []
    for y in range(0, 96, 48):
        for x in range(0, 96, 48):
            region = np.s_[y : y + 48, x : x + 48]
            for channel, bins, upper in [(0, 12, 180), (1, 8, 256), (2, 8, 256)]:
                hist = np.histogram(hsv[region][:, :, channel], bins=bins, range=(0, upper))[0]
                values.extend(np.sqrt(hist / max(1, hist.sum())))
            edges = np.histogram(
                angle[region] % 180, bins=9, range=(0, 180), weights=strength[region]
            )[0]
            values.extend(np.sqrt(edges / max(1, edges.sum())))
    vector = np.asarray(values, dtype=float)
    return (vector / max(1, np.linalg.norm(vector))).round(6).tolist()


def appearance(image: Image.Image, domain: str) -> dict:
    resized = image.convert("RGB")
    resized.thumbnail((768, 768))
    rgb = np.asarray(resized)
    face = None
    if str(domain).lower() in {"photo", "photograph", "фото"}:
        cascade = cv2.CascadeClassifier(
            cv2.data.haarcascades + "haarcascade_frontalface_default.xml"
        )
        faces = cascade.detectMultiScale(
            cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY), 1.1, 5, minSize=(48, 48)
        )
        if len(faces) == 1:
            x, y, w, h = faces[0]
            face = descriptor(rgb[y : y + h, x : x + w])
    return {"image": descriptor(rgb), "face": face}
