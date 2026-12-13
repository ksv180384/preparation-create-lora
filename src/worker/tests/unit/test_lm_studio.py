import base64
import hashlib
import io
from uuid import uuid4

import httpx
import pytest
from PIL import Image

from worker.integrations.lm_studio import ModelFailure, completion_text, native_model, request_json
from worker.integrations.model_image import image_url


def test_rejected_token_and_unavailable_connection_are_distinct():
    def offline(request):
        raise httpx.ConnectError("unavailable", request=request)

    for handler, code in [
        (offline, "CONNECT_FAILED"),
        (lambda _: httpx.Response(401), "AUTH_FAILED"),
    ]:
        with httpx.Client(transport=httpx.MockTransport(handler)) as client:
            with pytest.raises(ModelFailure) as failure:
                request_json(client, "GET", "http://local.invalid/v1/models")
            assert failure.value.code == code


def test_missing_native_api_keeps_loaded_unknown():
    with httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(404))) as client:
        status = native_model(client, {"model": "visible", "base_url": "http://local.invalid/v1"})
    assert status == {"loaded": "unknown", "vision_capability": "unknown"}


@pytest.mark.parametrize(
    ("status", "text", "code", "retry"),
    [
        (500, "CUDA out of memory", "OOM", False),
        (400, "model unloaded", "MODEL_UNLOADED", False),
        (500, "unknown failure", "UNKNOWN_INFERENCE", False),
        (429, "slow down", "RATE_LIMIT", True),
        (503, "server busy", "TEMPORARY_SERVER", True),
    ],
)
def test_inference_failures(status, text, code, retry):
    transport = httpx.MockTransport(
        lambda _: httpx.Response(status, text=text, headers={"Retry-After": "9"})
    )
    with httpx.Client(transport=transport) as client, pytest.raises(ModelFailure) as failure:
        request_json(client, "POST", "http://local.invalid/v1/chat/completions")
    assert failure.value.code == code
    assert failure.value.retryable == retry
    if status == 429:
        assert failure.value.retry_after == 9


def test_partial_model_output_never_becomes_a_caption():
    with pytest.raises(ModelFailure) as failure:
        completion_text(
            {"choices": [{"finish_reason": "length", "message": {"content": "partial"}}]}
        )
    assert failure.value.code == "OUTPUT_TRUNCATED"


@pytest.mark.parametrize(
    ("rect", "target", "size"), [([4, 0, 4, 4], [4, 4], (4, 4)), ([4, -2, 8, 8], [4, 4], (2, 2))]
)
def test_caption_contains_only_pixels_inside_the_selected_frame(
    tmp_path, monkeypatch, rect, target, size
):
    artifact = str(uuid4())
    path = tmp_path / artifact / "result.png"
    path.parent.mkdir()
    original = Image.new("RGB", (8, 4), "red")
    original.paste("blue", (4, 0, 8, 4))
    original.save(path)
    monkeypatch.setenv("ARTIFACTS_ROOT", str(tmp_path))
    inputs = {
        "artifact_id": artifact,
        "storage_key": artifact + "/result.png",
        "image_sha256": hashlib.sha256(path.read_bytes()).hexdigest(),
    }

    def decode(payload):
        return Image.open(io.BytesIO(base64.b64decode(image_url(payload).split(",")[1])))

    assert decode(inputs).tobytes() == original.tobytes()
    cropped = decode({**inputs, "frame_crop": {"source": [8, 4], "rect": rect, "target": target}})
    assert cropped.size == size
    assert cropped.getcolors() == [(size[0] * size[1], (0, 0, 255))]
