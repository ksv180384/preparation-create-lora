import errno
import json

import httpx
import pytest

from worker.integrations import lm_recovery

PROBE = {
    "attempt_id": "test",
    "started_ms": 1000,
    "issued_at": 2,
    "model": "vision",
    "base_url": "http://lm:1234/v1",
    "native_url": None,
    "token": None,
    "comfy_url": "http://comfy:8188",
    "comfy_configured": True,
}
MODEL = {"identifier": "vision", "instanceReference": "instance-a", "lastUsedTime": 1100}
OTHER = {"identifier": "other", "instanceReference": "instance-b", "lastUsedTime": 500}
IDLE = {"status": "idle", "queued": 0}
EMPTY = {"queue_running": [], "queue_pending": []}


@pytest.mark.parametrize(
    ("models", "states", "queue", "released"),
    [
        ([MODEL, OTHER], [IDLE, IDLE], EMPTY, True),
        ([MODEL], [{"status": "generating", "queued": 0}], EMPTY, False),
        ([MODEL], [{"status": "idle", "queued": 1}], EMPTY, False),
        ([MODEL, OTHER], [IDLE, {"status": "busy", "queued": 0}], EMPTY, False),
        ([MODEL], [IDLE], {**EMPTY, "queue_running": [["foreign-job"]]}, False),
        ([MODEL], [IDLE], {**EMPTY, "queue_pending": [["foreign-job"]]}, False),
        ([MODEL], [IDLE], {}, False),
        ([OTHER], [IDLE], EMPTY, False),
        ([{**MODEL, "lastUsedTime": 0}], [IDLE], EMPTY, False),
        ([MODEL, {**OTHER, "modelKey": "vision"}], [IDLE, IDLE], EMPTY, False),
        ([MODEL], [{"status": "idle"}], EMPTY, False),
    ],
)
def test_only_read_only_idle_probes_can_release(monkeypatch, models, states, queue, released):
    class Socket:
        def getstatus(self):
            return 101

        def send(self, raw):
            self.command = json.loads(raw)

        def recv(self):
            if "authVersion" in self.command:
                return '{"success":true}'
            call_id = self.command["callId"]
            if self.command["endpoint"] == "listLoaded":
                result = models
            else:
                assert self.command["endpoint"] == "getInstanceProcessingState"
                assert (
                    self.command["parameter"]["specifier"]["instanceReference"]
                    == models[call_id - 2]["instanceReference"]
                )
                result = states[call_id - 2]
            return json.dumps({"type": "rpcResult", "callId": call_id, "result": result})

        def close(self):
            pass

    def connect(address, **options):
        assert address == "ws://lm:1234/llm" and options["redirect_limit"] == 0
        return Socket()

    writes = []

    def send(client, request, **kwargs):
        if str(request.url) == "http://comfy:8188/queue":
            assert request.method == "GET"
            return httpx.Response(200, json=queue, request=request)
        if request.url.path == "/internal/lm-recovery":
            assert request.method == "GET"
            return httpx.Response(200, json=PROBE, request=request)
        assert str(request.url) == "http://studio/internal/attempts/test/lm-idle"
        assert request.method == "POST"
        writes.append(json.loads(request.content))
        return httpx.Response(204, request=request)

    monkeypatch.setattr(lm_recovery.websocket, "create_connection", connect)
    monkeypatch.setattr(httpx.Client, "send", send)
    with httpx.Client(base_url="http://studio") as api:
        lm_recovery.reconcile_lm_gpu(api)
    assert len(writes) == int(released)
    if released:
        assert writes[0]["comfy_status"] == "empty"
        assert writes[0]["last_used_ms"] == 1100


@pytest.mark.parametrize(
    ("configured", "reason", "expected"),
    [
        (False, errno.ECONNREFUSED, "not_listening"),
        (True, errno.ECONNREFUSED, None),
        (False, errno.ETIMEDOUT, None),
    ],
)
def test_unavailable_comfy_listener(monkeypatch, configured, reason, expected):
    def offline(client, url):
        raise httpx.ConnectError("unavailable") from OSError(reason, "unavailable")

    monkeypatch.setattr(httpx.Client, "get", offline)
    assert lm_recovery.comfy_status({**PROBE, "comfy_configured": configured}) == expected
