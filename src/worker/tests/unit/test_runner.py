import time
from datetime import UTC, datetime, timedelta
from threading import Event
from uuid import uuid4

import httpx
import pytest

from worker.runner import fixture, run_attempt


def assignment(seconds=60):
    return {
        "attempt_id": str(uuid4()),
        "lease_token": "token",
        "lease_expires_at": (datetime.now(UTC) + timedelta(seconds=seconds)).isoformat(),
        "input_fingerprint": "a" * 64,
    }


def test_heartbeat_runs_during_operation(tmp_path):
    beats = []
    attempt = assignment()

    def handler(request):
        beats.append(request.url.path)
        return httpx.Response(
            200, json={"control": "continue", "lease_expires_at": attempt["lease_expires_at"]}
        )

    def slow(attempt, lost, root):
        time.sleep(0.1)
        return fixture(attempt, lost, root)

    with httpx.Client(base_url="http://worker", transport=httpx.MockTransport(handler)) as client:
        result = run_attempt(client, "worker", attempt, slow, tmp_path, 0.01)
        assert result["bytes"] > 0
        assert beats.count("/internal/attempts/" + attempt["attempt_id"] + "/heartbeat") >= 2


def test_caption_survives_transient_heartbeat_errors(tmp_path):
    attempt = {**assignment(), "stage": "lm_caption"}
    renewed = Event()
    beats = 0
    results = []

    def handler(request):
        nonlocal beats
        if request.url.path.endswith("/lm-result"):
            results.append(request.url.path)
            return httpx.Response(204)
        if "/workers/" in request.url.path:
            return httpx.Response(503)
        beats += 1
        if beats == 1:
            raise httpx.ReadTimeout("Lost renewal response", request=request)
        if beats >= 3:
            renewed.set()
        return httpx.Response(
            200, json={"control": "continue", "lease_expires_at": attempt["lease_expires_at"]}
        )

    def caption(attempt, lost, root):
        assert renewed.wait(2)
        return {"result": {"caption": "A test frame"}}

    with httpx.Client(base_url="http://worker", transport=httpx.MockTransport(handler)) as client:
        assert run_attempt(client, "worker", attempt, caption, tmp_path, 0.01)
    assert results == ["/internal/attempts/" + attempt["attempt_id"] + "/lm-result"]


@pytest.mark.parametrize("status", [409, 503])
def test_caption_with_rejected_or_expired_lease_is_not_published(tmp_path, status):
    attempt = {**assignment(0.5), "stage": "lm_caption"}
    paths = []

    def handler(request):
        paths.append(request.url.path)
        return httpx.Response(status)

    def caption(attempt, lost, root):
        assert lost.wait(2)
        return {"result": {"caption": "A late result"}}

    with httpx.Client(base_url="http://worker", transport=httpx.MockTransport(handler)) as client:
        assert run_attempt(client, "worker", attempt, caption, tmp_path, 0.02) is None
    assert set(paths) == {"/internal/attempts/" + attempt["attempt_id"] + "/heartbeat"}
    assert (len(paths) == 1) == (status == 409)


def test_lost_complete_response_recovers_the_existing_receipt(tmp_path):
    calls = []
    attempt = assignment()

    def handler(request):
        calls.append(request.method)
        if request.method == "POST":
            raise httpx.ReadTimeout("Lost response", request=request)
        assert request.headers["X-Lease-Token"] == attempt["lease_token"]
        return httpx.Response(200, json={"status": "publishing", "receipt_id": str(uuid4())})

    with httpx.Client(base_url="http://worker", transport=httpx.MockTransport(handler)) as client:
        assert run_attempt(client, "worker", attempt, fixture, tmp_path)["bytes"] > 0
        assert calls == ["POST", "GET"]
