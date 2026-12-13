import errno
import json
import logging
import re
from contextlib import closing
from urllib.parse import urlsplit, urlunsplit
from uuid import uuid4

import httpx
import websocket

logger = logging.getLogger(__name__)


def _read_rpc(socket, call_id: int, endpoint: str, **params):
    call = {"type": "rpcCall", "endpoint": endpoint, "callId": call_id}
    if params:
        call["parameter"] = params
    socket.send(json.dumps(call))
    reply = json.loads(socket.recv())
    if (
        not isinstance(reply, dict)
        or reply.get("type") != "rpcResult"
        or reply.get("callId") != call_id
    ):
        raise ValueError("Unexpected LM Studio status reply")
    return reply.get("result")


def idle_model(probe: dict) -> int | None:
    """Read the processing state used by lms ps, from this attempt's server."""
    url = urlsplit(probe["native_url"] or probe["base_url"])
    suffix = "/api/v1" if probe["native_url"] else "/v1"
    if not url.path.endswith(suffix) or url.scheme not in {"http", "https"}:
        return None
    path = url.path.removesuffix(suffix) + "/llm"
    address = urlunsplit(("wss" if url.scheme == "https" else "ws", url.netloc, path, "", ""))
    identifier, passkey = "guest:" + str(uuid4()), str(uuid4())
    if probe["token"]:
        match = re.fullmatch(r"sk-lm-([A-Za-z0-9]{8}):([A-Za-z0-9]{20})", probe["token"])
        if not match:
            return None
        identifier, passkey = match.groups()

    with closing(
        websocket.create_connection(
            address, timeout=3, redirect_limit=0, http_no_proxy=["*"], suppress_origin=True
        )
    ) as socket:
        if socket.getstatus() != 101:
            return None
        socket.send(
            json.dumps({"authVersion": 1, "clientIdentifier": identifier, "clientPasskey": passkey})
        )
        auth = json.loads(socket.recv())
        if not isinstance(auth, dict) or auth.get("success") is not True:
            return None
        models = _read_rpc(socket, 1, "listLoaded")
        if not isinstance(models, list) or not all(isinstance(row, dict) for row in models):
            return None
        matching = [m for m in models if probe["model"] in (m.get("identifier"), m.get("modelKey"))]
        if len(matching) != 1:
            return None
        last_used = matching[0].get("lastUsedTime")
        if type(last_used) is not int or last_used < probe["started_ms"]:
            return None
        for call_id, model in enumerate(models, start=2):
            reference = model.get("instanceReference")
            if not isinstance(reference, str) or not reference:
                return None
            state = _read_rpc(
                socket,
                call_id,
                "getInstanceProcessingState",
                specifier={"type": "instanceReference", "instanceReference": reference},
                throwIfNotFound=True,
            )
            if not isinstance(state, dict) or state.get("status") != "idle":
                return None
            if type(state.get("queued")) is not int or state["queued"] != 0:
                return None
        return last_used


def comfy_status(probe: dict) -> str | None:
    try:
        with httpx.Client(timeout=3, trust_env=False) as client:
            queue = client.get(probe["comfy_url"] + "/queue").raise_for_status().json()
    except httpx.ConnectError as error:
        # A refused connection on the optional default port means no listener.
        cause = error
        while cause is not None:
            if (
                isinstance(cause, OSError)
                and cause.errno == errno.ECONNREFUSED
                and not probe["comfy_configured"]
            ):
                return "not_listening"
            cause = cause.__cause__ or cause.__context__
        return None
    if (
        isinstance(queue, dict)
        and queue.get("queue_running") == []
        and queue.get("queue_pending") == []
    ):
        return "empty"
    return None


def reconcile_lm_gpu(api: httpx.Client) -> None:
    try:
        response = api.get("/internal/lm-recovery").raise_for_status()
        if response.status_code == 204:
            return
        probe = response.json()
        comfy = comfy_status(probe)
        if not comfy:
            return
        last_used = idle_model(probe)
        if last_used is None:
            return
        api.post(
            "/internal/attempts/" + probe["attempt_id"] + "/lm-idle",
            json={
                "model": probe["model"],
                "last_used_ms": last_used,
                "issued_at": probe["issued_at"],
                "status": "idle",
                "queued": 0,
                "comfy_url": probe["comfy_url"],
                "comfy_status": comfy,
            },
        ).raise_for_status()
    except (httpx.HTTPError, websocket.WebSocketException, OSError, ValueError, KeyError) as error:
        logger.warning("Cannot verify LM GPU state: %s", type(error).__name__)
