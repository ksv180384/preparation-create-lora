import httpx
import pytest

from worker.api.client import api_is_ready


@pytest.mark.parametrize(
    ("status", "body", "expected"),
    [(200, '{"status":"ready"}', True), (503, "unavailable", False), (200, "gateway", False)],
)
def test_api_readiness(status: int, body: str, expected: bool) -> None:
    def reply(request: httpx.Request) -> httpx.Response:
        assert request.url.path == "/internal/ready"
        return httpx.Response(status, text=body)

    with httpx.Client(base_url="http://gateway", transport=httpx.MockTransport(reply)) as client:
        assert api_is_ready(client) is expected
