"""Measure one configured model using the public studio API and a prepared draft."""

import argparse
import http.cookiejar
import json
import subprocess
import threading
import time
import urllib.parse
import urllib.request
from pathlib import Path

parser = argparse.ArgumentParser()
parser.add_argument("url")
parser.add_argument("draft")
parser.add_argument("model")
parser.add_argument("output", type=Path)
args = parser.parse_args()
cookies = http.cookiejar.CookieJar()
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))


def request(path, method="GET", data=None):
    token = next((urllib.parse.unquote(c.value) for c in cookies if c.name == "XSRF-TOKEN"), "")
    req = urllib.request.Request(
        args.url + "/api/" + path,
        data=json.dumps(data).encode() if data is not None else None,
        method=method,
        headers={
            "Accept": "application/json",
            "Content-Type": "application/json",
            "X-XSRF-TOKEN": token,
        },
    )
    with client.open(req, timeout=60) as response:
        return json.load(response).get("data")


request("bootstrap")
settings = request("integrations/lm-studio")
if settings["model"] != args.model:
    request(
        "integrations/lm-studio",
        "PUT",
        {
            **{k: settings[k] for k in ("base_url", "native_url", "timeout")},
            "expected_version": settings["version"],
            "model": args.model,
        },
    )
draft = request("drafts/" + args.draft)
done = threading.Event()
memory = []


def sample():
    while not done.is_set():
        value = subprocess.check_output(
            ["nvidia-smi", "--query-gpu=memory.used", "--format=csv,noheader,nounits"], text=True
        )
        memory.append(int(value.strip().splitlines()[0]))
        done.wait(0.5)


thread = threading.Thread(target=sample, daemon=True)
thread.start()
rows = []
try:
    for item in sorted(draft["items"], key=lambda i: i["name"]):
        path = "drafts/" + args.draft + "/items/" + item["id"] + "/generate-caption"
        start = time.monotonic()
        job = request(
            path,
            "POST",
            {
                "expected_version": item["version"],
                "language": "en",
                "goal": "character",
                "detail": "short",
            },
        )
        while time.monotonic() - start < 660:
            status = request("lm-requests/" + job["id"])
            if status["status"] in {"succeeded", "failed", "cancelled"}:
                break
            time.sleep(0.4)
        else:
            raise TimeoutError(job["id"])
        text = (status.get("result") or {}).get("caption", "")
        rows.append(
            {
                "frame": item["name"],
                "seconds": round(time.monotonic() - start, 2),
                "status": status["status"],
                "error": status["error"],
                "caption": text,
            }
        )
        result = {"model": args.model, "peak_device_mib": max(memory, default=None), "frames": rows}
        args.output.write_text(json.dumps(result, ensure_ascii=False, indent=2))
        print(item["name"], rows[-1]["seconds"], status["status"], flush=True)
finally:
    done.set()
    thread.join()
