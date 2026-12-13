import os
from dataclasses import dataclass
from urllib.parse import urlsplit


@dataclass(frozen=True)
class Config:
    api_url: str
    probe_interval: int
    api_token: str

    @classmethod
    def from_env(cls) -> "Config":
        api_url = os.environ.get("INTERNAL_API_URL", "http://pcl-nginx:8081").rstrip("/")
        parts = urlsplit(api_url)
        if parts.scheme not in {"http", "https"} or not parts.hostname:
            raise ValueError("INTERNAL_API_URL must be an HTTP URL")
        try:
            interval = int(os.environ.get("WORKER_PROBE_INTERVAL", "15"))
        except ValueError as exc:
            raise ValueError("WORKER_PROBE_INTERVAL must be an integer") from exc
        if interval < 1:
            raise ValueError("WORKER_PROBE_INTERVAL must be positive")
        token = os.environ.get("INTERNAL_API_TOKEN", "")
        if not token:
            raise ValueError("INTERNAL_API_TOKEN must be configured")
        return cls(api_url=api_url, probe_interval=interval, api_token=token)
