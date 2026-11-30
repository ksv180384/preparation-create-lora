import argparse
import logging
import signal
from threading import Event

import httpx

from worker.api.client import api_is_ready
from worker.config import Config

logger = logging.getLogger(__name__)


def main() -> int:
    parser = argparse.ArgumentParser(description="LoRA Dataset Studio worker")
    parser.add_argument(
        "--check", action="store_true", help="Check internal API readiness and exit"
    )
    args = parser.parse_args()
    logging.basicConfig(level=logging.INFO, format="%(levelname)s %(name)s %(message)s")
    logging.getLogger("httpx").setLevel(logging.WARNING)
    config = Config.from_env()
    stopping = Event()

    def stop(signum: int, frame: object) -> None:
        stopping.set()

    signal.signal(signal.SIGTERM, stop)
    signal.signal(signal.SIGINT, stop)
    with httpx.Client(base_url=config.api_url, timeout=3, trust_env=False) as client:
        if args.check:
            return 0 if api_is_ready(client) else 1

        previous = None
        while not stopping.is_set():
            ready = api_is_ready(client)
            if ready != previous:
                logger.info("Internal API %s", "ready" if ready else "unavailable")
                previous = ready
            stopping.wait(config.probe_interval)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
