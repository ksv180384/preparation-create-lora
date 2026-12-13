import httpx


def api_is_ready(client: httpx.Client) -> bool:
    try:
        response = client.get("/internal/ready")
        response.raise_for_status()
        payload = response.json()
        return isinstance(payload, dict) and payload.get("status") == "ready"
    except (httpx.HTTPError, ValueError):
        return False
