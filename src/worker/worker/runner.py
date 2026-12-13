import hashlib
import logging
import os
import random
import struct
import time
import zlib
from collections.abc import Callable
from datetime import UTC, datetime
from importlib.util import find_spec
from pathlib import Path
from threading import Event, Thread
from uuid import UUID

import httpx

from worker.integrations.comfy import generate
from worker.integrations.lm_recovery import reconcile_lm_gpu
from worker.integrations.lm_studio import ModelFailure, run_model_request
from worker.stages.analysis import analyze
from worker.stages.images import prepare_image

logger = logging.getLogger(__name__)


def fixture(attempt: dict, lost: Event, root: Path) -> dict:
    """A deterministic one-pixel PNG exercises the publication pipeline without a model."""
    directory = root / str(UUID(attempt["attempt_id"]))
    directory.mkdir(mode=0o700, exist_ok=True)
    if lost.is_set():
        raise InterruptedError

    def chunk(tag: bytes, data: bytes) -> bytes:
        return struct.pack(">I", len(data)) + tag + data + struct.pack(">I", zlib.crc32(tag + data))

    data = b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", 1, 1, 8, 2, 0, 0, 0))
    data += chunk(b"IDAT", zlib.compress(b"\x00\x40\x80\xff")) + chunk(b"IEND", b"")
    filename = "result.png"
    with (directory / filename).open("xb") as target:
        target.write(data)
    return {"filename": filename, "bytes": len(data), "sha256": hashlib.sha256(data).hexdigest()}


def run_attempt(
    client: httpx.Client,
    worker_id: str,
    attempt: dict,
    operation: Callable[[dict, Event, Path], dict],
    root: Path,
    interval: float = 10,
) -> dict | None:
    context = {name: attempt.get(name) for name in ("correlation_id", "attempt_id", "item_id")}
    context["job_id"] = attempt.get("correlation_id")
    logger.info("attempt.started", extra=context)
    done, lost = Event(), Event()
    path = "/internal/attempts/" + attempt["attempt_id"]
    token = {"lease_token": attempt["lease_token"]}

    def heartbeat() -> None:
        expires_at = datetime.fromisoformat(attempt["lease_expires_at"])
        while True:
            remaining = (expires_at - datetime.now(UTC)).total_seconds()
            if done.wait(min(interval, max(0, remaining))):
                return
            if datetime.now(UTC) >= expires_at:
                lost.set()
                return
            try:
                reply = client.post(path + "/heartbeat", json=token)
                reply.raise_for_status()
            except httpx.HTTPError as error:
                if isinstance(error, httpx.HTTPStatusError) and (
                    not error.response.is_server_error
                    and error.response.status_code not in {408, 429}
                ):
                    lost.set()
                    return
                logger.warning("Attempt heartbeat failed: %s", type(error).__name__, extra=context)
                continue
            renewal = reply.json()
            expires_at = datetime.fromisoformat(renewal["lease_expires_at"])
            if renewal["control"] == "cancel":
                lost.set()
                return
            try:
                client.post(f"/internal/workers/{worker_id}/heartbeat").raise_for_status()
            except httpx.HTTPError as error:
                logger.warning("Worker heartbeat failed: %s", type(error).__name__, extra=context)

    thread = Thread(target=heartbeat, daemon=True)
    thread.start()
    try:
        try:
            output = operation(attempt, lost, root)
        except ModelFailure as error:
            if not lost.is_set():
                client.post(
                    path + "/fail",
                    json={
                        **token,
                        "code": error.code,
                        "retryable": error.retryable,
                        "retry_after": error.retry_after,
                    },
                ).raise_for_status()
            return None
        except (OSError, ValueError):
            if not lost.is_set():
                client.post(
                    path + "/fail", json={**token, "code": "INVALID_OUTPUT", "retryable": False}
                ).raise_for_status()
            return None
        if not lost.is_set():
            if attempt.get("stage", "").startswith(("lm_", "cv_")):
                endpoint = (
                    "/analysis-result" if attempt["stage"].startswith("cv_") else "/lm-result"
                )
                for retry in range(3):
                    try:
                        client.post(path + endpoint, json={**token, **output}).raise_for_status()
                        return output
                    except httpx.TransportError:
                        if retry == 2 or lost.wait(1):
                            raise
                return None
            payload = {**token, **output, "input_fingerprint": attempt["input_fingerprint"]}
            for retry in range(3):
                try:
                    client.post(
                        path + "/complete",
                        json=payload,
                        headers={"Idempotency-Key": attempt["attempt_id"]},
                    ).raise_for_status()
                    return output
                except httpx.TransportError:
                    try:
                        previous = client.get(
                            path, headers={"X-Lease-Token": attempt["lease_token"]}
                        )
                        if previous.is_success and previous.json().get("receipt_id"):
                            return output
                    except httpx.TransportError:
                        pass
                    if retry == 2 or lost.wait(1):
                        raise
    finally:
        done.set()
        thread.join()
    return None


def run_loop(client: httpx.Client, stopping: Event) -> None:
    def model_stage(attempt: dict, lost: Event, _root: Path) -> dict:
        return run_model_request(client, attempt, lost)

    def comfy_stage(attempt: dict, lost: Event, root: Path) -> dict:
        return generate(client, attempt, lost, root)

    worker_id = None
    operations = {
        "comfy_generate": comfy_stage,
        "comfy_recover": comfy_stage,
        "fixture": fixture,
        "normalize": prepare_image,
        "cv_quality": analyze,
        "cv_people": analyze,
        "cv_embedding": analyze,
        "thumbnail": prepare_image,
        "transform": prepare_image,
    }
    operations.update(dict.fromkeys(["lm_check", "lm_vision", "lm_caption"], model_stage))
    from worker.stages.yoloe import MODELS

    if (MODELS / "yoloe-26m-seg.pt").is_file() and find_spec("ultralytics"):
        operations.update(dict.fromkeys(["cv_yoloe", "yoloe_mask"], analyze))
    stages = list(operations)
    next_recovery_check = 0.0
    while not stopping.is_set():
        try:
            if worker_id is None:
                reply = client.post("/internal/workers/register", json={"stages": stages})
                reply.raise_for_status()
                worker_id = reply.json()["worker_id"]
            client.post(f"/internal/workers/{worker_id}/heartbeat").raise_for_status()
            if time.monotonic() >= next_recovery_check:
                reconcile_lm_gpu(client)
                next_recovery_check = time.monotonic() + 10
            reply = client.post(
                "/internal/tasks/claim", json={"worker_id": worker_id, "stages": stages}
            )
            reply.raise_for_status()
            if reply.status_code != 204:
                run_attempt(
                    client,
                    worker_id,
                    reply.json(),
                    operations[reply.json()["stage"]],
                    Path(os.getenv("ATTEMPTS_ROOT", "/studio/attempts")),
                )
                continue
        except (httpx.HTTPError, OSError, ValueError) as error:
            logger.warning("Worker request failed: %s", type(error).__name__)
            if isinstance(error, httpx.HTTPStatusError) and error.response.status_code == 404:
                worker_id = None
        stopping.wait(random.uniform(1, 5))
