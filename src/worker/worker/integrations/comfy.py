"""Submit the studio's pinned outpaint graph and fetch its owned lossless candidate."""

import hashlib
import io
import json
import os
import time
from pathlib import Path
from threading import Event
from uuid import UUID

import httpx
from PIL import Image

from worker.errors import ModelFailure
from worker.stages import scene_removal
from worker.stages.outpaint import compose, conditioning_canvas, retained_reference
from worker.stages.result_qa import inspect_result

KLEIN_WORKFLOW = "background-flux2-klein-9b-v1"
LEGACY_WORKFLOW = "background-sd15-v1"
FREE_MIB = 5120


def graph(inputs: dict) -> dict:
    revision = inputs.get("workflow_revision", LEGACY_WORKFLOW)
    if revision not in (KLEIN_WORKFLOW, LEGACY_WORKFLOW):
        raise ModelFailure("WORKFLOW_CHANGED")
    path = Path(os.getenv("WORKFLOWS_ROOT", "/studio-workflows")) / (revision + ".json")
    raw = path.read_bytes()
    if hashlib.sha256(raw).hexdigest() != inputs["workflow_hash"]:
        raise ModelFailure("WORKFLOW_CHANGED")
    prompt = json.loads(raw)
    if revision == KLEIN_WORKFLOW:
        if inputs["plan"].get("kind") == "scene_removal":
            prompt["instruction"]["inputs"]["text"] = inputs["plan"]["instruction"]
        prompt["noise"]["inputs"]["noise_seed"] = inputs["seed"]
        width, height = inputs["plan"]["canvas"]
        prompt["trim"]["inputs"].update(width=width, height=height)
    else:
        prompt["6"]["inputs"]["seed"] = inputs["seed"]
    return prompt


def image_input(inputs: dict) -> bytes:
    if inputs["plan"]["kind"] == "scene_removal":
        canvas = scene_removal.conditioning(inputs)
    else:
        canvas = outpaint_input(inputs)
    output = io.BytesIO()
    canvas.save(output, "PNG")
    return output.getvalue()


def outpaint_input(inputs: dict) -> Image.Image:
    plan = inputs["plan"]
    reference = retained_reference(inputs)
    offset = tuple(plan["offset"])
    width, height = plan["canvas"]
    if inputs.get("workflow_revision") == KLEIN_WORKFLOW:
        # Pad at the far edges for the FLUX latent grid. The graph trims after decoding.
        width, height = (width + 15) // 16 * 16, (height + 15) // 16 * 16
        canvas = conditioning_canvas(reference, (width, height), offset)
    else:
        canvas = Image.new("RGBA", (width, height), (127, 127, 127, 0))
        canvas.paste(reference.convert("RGB"), offset)
    return canvas


def owned_entry(entry, run: str) -> bool:
    return len(entry) >= 4 and entry[1] == run and entry[3].get("client_id") == run


def has_gpu_budget(http: httpx.Client, devices: list, prompt: dict) -> bool:
    cuda = [device for device in devices if device.get("type") == "cuda"]
    minimum = FREE_MIB * 2**20
    if any(device.get("vram_free", 0) >= minimum for device in cuda):
        return True
    # ComfyUI includes unused PyTorch reservations in vram_free. Count active
    # allocations only for a warm repeat of this studio's own Klein graph.
    if "diffusion" not in prompt or not any(
        device.get("vram_free", 0)
        + max(0, device.get("torch_vram_total", 0) - device.get("torch_vram_free", 0))
        >= minimum
        for device in cuda
    ):
        return False
    history = http.get("/history", params={"max_items": 1}).raise_for_status().json()
    for run, record in history.items():
        entry = record.get("prompt", [])
        if record.get("status", {}).get("status_str") != "success" or not owned_entry(entry, run):
            continue
        previous = entry[2]
        return previous.get("8", {}).get("inputs", {}).get(
            "filename_prefix"
        ) == "studio/" + run and all(
            previous.get(node) == prompt[node] for node in ("diffusion", "encoder", "vae")
        )
    return False


def result_file(http: httpx.Client, history: dict, run: str, attempt: dict, root: Path) -> dict:
    if not owned_entry(history.get("prompt", []), run):
        raise ModelFailure("COMFY_OWNERSHIP_MISMATCH")
    if history.get("status", {}).get("status_str") != "success":
        messages = history.get("status", {}).get("messages", [])
        for kind, details in messages:
            if kind == "execution_error" and "OutOfMemory" in str(
                details.get("exception_type", "")
            ):
                raise ModelFailure("COMFY_GPU_OOM")
        raise ModelFailure("COMFY_REMOTE_FAILED")
    outputs = history.get("outputs", {}).get("8", {}).get("images", [])
    if len(outputs) != 1:
        raise ModelFailure("COMFY_OUTPUT_MISSING")
    file = outputs[0]
    name = file.get("filename", "")
    if (
        file.get("subfolder") != "studio"
        or file.get("type") != "output"
        or not name.startswith(run + "_")
        or not name.endswith(".png")
        or Path(name).name != name
    ):
        raise ModelFailure("COMFY_OUTPUT_MISMATCH")
    folder = root / str(UUID(attempt["attempt_id"]))
    folder.mkdir(mode=0o700, exist_ok=True)
    file_path = folder / "comfy.png"
    with (
        http.stream(
            "GET", "/view", params={k: file[k] for k in ("filename", "subfolder", "type")}
        ) as reply,
        file_path.open("xb") as target,
    ):
        reply.raise_for_status()
        size = 0
        for chunk in reply.iter_bytes():
            size += len(chunk)
            if size > 16 * 1024 * 1024:
                raise ModelFailure("COMFY_OUTPUT_TOO_LARGE")
            target.write(chunk)
    with Image.open(file_path, formats=["PNG"]) as image:
        if list(image.size) != attempt["inputs"]["plan"]["canvas"]:
            raise ModelFailure("COMFY_OUTPUT_SIZE")
        image.verify()
    final = folder / "result.png"
    inputs = attempt["inputs"]
    composition = qa = None
    if inputs["plan"]["kind"] == "scene_removal":
        scene_removal.compose(file_path, final, inputs)
    else:
        composition = compose(file_path, final, inputs)
        if "mask_key" in inputs:
            qa = inspect_result(final, inputs)
    with final.open("rb") as stream:
        return {
            "composition": composition,
            "qa": qa,
            "filename": final.name,
            "bytes": final.stat().st_size,
            "sha256": hashlib.file_digest(stream, "sha256").hexdigest(),
        }


def generate(internal: httpx.Client, attempt: dict, lost: Event, root: Path) -> dict:
    inputs = attempt["inputs"]
    run = str(UUID(inputs["run_id"]))

    def phase(state: str, external: str | None = None, **metadata):
        internal.post(
            "/internal/attempts/" + attempt["attempt_id"] + "/generation-progress",
            json={
                "lease_token": attempt["lease_token"],
                "phase": state,
                "external_id": external,
                **metadata,
            },
        ).raise_for_status()

    submitted = False
    try:
        with httpx.Client(
            base_url=inputs["base_url"],
            timeout=httpx.Timeout(20, connect=4),
            follow_redirects=False,
        ) as http:
            if attempt["stage"] != "comfy_recover":
                stats = http.get("/system_stats").raise_for_status().json()
                if not isinstance(stats, dict) or not isinstance(stats.get("devices"), list):
                    raise ModelFailure("COMFY_STATS_UNAVAILABLE")
                system = stats.get("system")
                runtime = system.get("comfyui_version") if isinstance(system, dict) else None
                phase("preparing", runtime=runtime if isinstance(runtime, str) else None)
                prompt = graph(inputs)
                queue = http.get("/queue").raise_for_status().json()
                if queue.get("queue_running") or queue.get("queue_pending"):
                    raise ModelFailure("COMFY_BUSY")
                if not has_gpu_budget(http, stats["devices"], prompt):
                    raise ModelFailure("COMFY_VRAM_REQUIRED")
                filename = run + ".png"
                upload = (
                    http.post(
                        "/upload/image",
                        files={"image": (filename, image_input(inputs), "image/png")},
                        data={"type": "input", "subfolder": "studio"},
                    )
                    .raise_for_status()
                    .json()
                )
                if upload.get("name") != filename or upload.get("subfolder") != "studio":
                    raise ModelFailure("COMFY_UPLOAD_MISMATCH")
                prompt["2"]["inputs"]["image"] = "studio/" + filename
                prompt["8"]["inputs"]["filename_prefix"] = "studio/" + run
                if lost.is_set():
                    raise InterruptedError
                phase("submitting")
                submitted = True
                response = http.post(
                    "/prompt", json={"prompt": prompt, "prompt_id": run, "client_id": run}
                )
                if response.status_code == 400:
                    raise ModelFailure("COMFY_GRAPH_REJECTED")
                if response.raise_for_status().json().get("prompt_id") != run:
                    raise ModelFailure("UNKNOWN_INFERENCE")
                phase("submitted", run)
            else:
                submitted = True
            deadline = time.monotonic() + 360
            running = False
            while not lost.is_set():
                record = http.get("/history/" + run).raise_for_status().json().get(run)
                if record:
                    result = result_file(http, record, run, attempt, root)
                    metadata = {k: result.pop(k) for k in ("composition", "qa")}
                    phase("fetched", run, **{k: v for k, v in metadata.items() if v is not None})
                    return result
                if not running and attempt["stage"] != "comfy_recover":
                    queue = http.get("/queue").raise_for_status().json()
                    if any(owned_entry(entry, run) for entry in queue.get("queue_running", [])):
                        phase("running", run)
                        running = True
                if time.monotonic() >= deadline:
                    raise ModelFailure("UNKNOWN_INFERENCE")
                lost.wait(1)
            raise InterruptedError
    except (httpx.HTTPError, KeyError, ValueError) as exc:
        raise ModelFailure("UNKNOWN_INFERENCE" if submitted else "COMFY_CONNECTION_FAILED") from exc
