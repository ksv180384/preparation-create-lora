import argparse
import logging
import signal
from threading import Event

import httpx

from worker.api.client import api_is_ready
from worker.config import Config
from worker.logging_config import configure_logging
from worker.runner import run_loop

logger = logging.getLogger(__name__)


def main() -> int:
    parser = argparse.ArgumentParser(description="LoRA Dataset Studio worker")
    parser.add_argument(
        "--check", action="store_true", help="Check internal API readiness and exit"
    )
    args = parser.parse_args()
    configure_logging()
    try:
        config = Config.from_env()
    except ValueError as exc:
        logger.error("%s", exc)
        return 2
    stopping = Event()

    def stop(signum: int, frame: object) -> None:
        stopping.set()

    signal.signal(signal.SIGTERM, stop)
    signal.signal(signal.SIGINT, stop)
    with httpx.Client(
        base_url=config.api_url,
        headers={"Authorization": f"Bearer {config.api_token}"},
        timeout=3,
        trust_env=False,
    ) as client:
        if args.check:
            return 0 if api_is_ready(client) else 1

        run_loop(client, stopping)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
