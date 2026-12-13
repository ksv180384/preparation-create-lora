import hashlib
import io
import json
from threading import Event
from uuid import uuid4

import httpx
import pytest
from PIL import Image

from worker.errors import ModelFailure
from worker.integrations import comfy


def test_klein_padding_mask_and_seed_leave_legacy_jobs_unchanged(tmp_path, monkeypatch):
    monkeypatch.setenv("ARTIFACTS_ROOT", str(tmp_path))
    monkeypatch.setenv("WORKFLOWS_ROOT", str(tmp_path))
    image = tmp_path / "source.png"
    source = Image.new("RGBA", (8, 8), "blue")
    source.putpixel((0, 7), (0, 255, 0, 0))
    source.save(image)
    inputs = {
        "seed": 93,
        "source_key": image.name,
        "source_sha256": hashlib.sha256(image.read_bytes()).hexdigest(),
        "plan": {
            "kind": "canvas",
            "source": [8, 8],
            "canvas": [24, 40],
            "retained": [8, 8],
            "offset": [3, 5],
        },
    }
    for revision, nodes in [
        (comfy.LEGACY_WORKFLOW, ["6"]),
        (comfy.KLEIN_WORKFLOW, ["trim", "noise"]),
    ]:
        raw = json.dumps({node: {"inputs": {}} for node in nodes}).encode()
        (tmp_path / (revision + ".json")).write_bytes(raw)
        inputs["workflow_hash"] = hashlib.sha256(raw).hexdigest()
        if revision == comfy.KLEIN_WORKFLOW:
            inputs["workflow_revision"] = revision
        graph = comfy.graph(inputs)
        with Image.open(io.BytesIO(comfy.image_input(inputs))) as canvas:
            assert canvas.getchannel("A").getbbox() == (3, 5, 11, 13)
            if revision == comfy.LEGACY_WORKFLOW:
                assert graph["6"]["inputs"]["seed"] == 93
                assert canvas.size == (24, 40)
                assert canvas.getpixel((11, 5)) == (127, 127, 127, 0)
            else:
                assert graph["noise"]["inputs"]["noise_seed"] == 93
                assert graph["trim"]["inputs"] == {"width": 24, "height": 40}
                assert canvas.size == (32, 48)
                assert canvas.getpixel((10, 5)) == (0, 0, 255, 255)
                red, green, blue, alpha = canvas.getpixel((11, 5))
                assert max(red, green) < 5 and blue > 250 and alpha == 0
                assert canvas.getpixel((2, 12)) == (127, 127, 127, 0)
                assert sorted(canvas.getchannel("A").getcolors()) == [(64, 255), (32 * 48 - 64, 0)]
    inputs["workflow_hash"] = "0" * 64
    with pytest.raises(ModelFailure, match="WORKFLOW_CHANGED"):
        comfy.graph(inputs)


@pytest.mark.parametrize("runtime", ["0.47.0", None])
def test_version_is_metadata_and_graph_rejection_is_reported(runtime, tmp_path, monkeypatch):
    run = str(uuid4())
    attempt = {
        "stage": "comfy_generate",
        "attempt_id": str(uuid4()),
        "lease_token": "lease",
        "inputs": {"run_id": run, "base_url": "http://comfy", "runtime": "0.46.0"},
    }
    phases = []
    requests = []

    def external(request):
        requests.append(request.url.path)
        replies = {
            "/system_stats": {
                "devices": [{"type": "cuda", "vram_free": 6 << 30}],
                "system": {"comfyui_version": runtime} if runtime else {},
            },
            "/queue": {"queue_running": [], "queue_pending": []},
            "/upload/image": {"name": run + ".png", "subfolder": "studio"},
            "/prompt": {},
        }
        return httpx.Response(
            400 if request.url.path == "/prompt" else 200, json=replies[request.url.path]
        )

    def progress(request):
        phases.append(json.loads(request.content))
        return httpx.Response(204)

    client = httpx.Client
    with client(base_url="http://studio", transport=httpx.MockTransport(progress)) as internal:
        monkeypatch.setattr(comfy, "graph", lambda _: {"2": {"inputs": {}}, "8": {"inputs": {}}})
        monkeypatch.setattr(comfy, "image_input", lambda _: b"image")
        monkeypatch.setattr(
            httpx, "Client", lambda **kw: client(**kw, transport=httpx.MockTransport(external))
        )
        with pytest.raises(ModelFailure, match="COMFY_GRAPH_REJECTED"):
            comfy.generate(internal, attempt, Event(), tmp_path)
    assert phases[0]["phase"] == "preparing" and phases[0]["runtime"] == runtime
    assert requests == ["/system_stats", "/queue", "/upload/image", "/prompt"]


def test_warm_gpu_budget_only_counts_own_matching_model_allocations():
    models = {name: {"inputs": {"name": name}} for name in ("diffusion", "encoder", "vae")}
    previous = {**models, "8": {"inputs": {"filename_prefix": "studio/run"}}}
    entry = [0, "run", previous, {"client_id": "run"}]
    record = {"run": {"status": {"status_str": "success"}, "prompt": entry}}
    gpu = {
        "type": "cuda",
        "vram_free": 2 << 30,
        "torch_vram_total": 4 << 30,
        "torch_vram_free": 1 << 30,
    }
    with httpx.Client(
        base_url="http://test",
        transport=httpx.MockTransport(lambda r: httpx.Response(200, json=record)),
    ) as http:
        assert comfy.has_gpu_budget(http, [gpu], models)
        assert not comfy.has_gpu_budget(http, [{**gpu, "torch_vram_free": 2 << 30}], models)
        assert not comfy.has_gpu_budget(
            http, [gpu], {**models, "vae": {"inputs": {"name": "other"}}}
        )
        entry[3]["client_id"] = "another-client"
        assert not comfy.has_gpu_budget(http, [gpu], models)
        assert not comfy.has_gpu_budget(http, [gpu], {})
