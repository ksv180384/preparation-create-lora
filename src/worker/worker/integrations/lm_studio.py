import json
import time
from datetime import UTC, datetime
from email.utils import parsedate_to_datetime
from threading import Event

import httpx

from worker.errors import ModelFailure
from worker.integrations.caption_prompt import prompt_for, validate_caption
from worker.integrations.model_image import image_url


def request_json(client: httpx.Client, method: str, url: str, **kwargs) -> dict:
    try:
        response = client.request(method, url, **kwargs)
    except httpx.ConnectError as error:
        raise ModelFailure("CONNECT_FAILED", True) from error
    except httpx.ConnectTimeout as error:
        raise ModelFailure("CONNECT_FAILED", True) from error
    except httpx.TimeoutException as error:
        raise ModelFailure(
            "READ_TIMEOUT" if method == "POST" else "CONNECT_FAILED", method == "GET"
        ) from error
    except httpx.TransportError as error:
        raise ModelFailure(
            "UNKNOWN_INFERENCE" if method == "POST" else "CONNECT_FAILED", method == "GET"
        ) from error
    if response.status_code in {401, 403}:
        raise ModelFailure("AUTH_FAILED")
    if response.is_error:
        detail = response.text[:4096].lower()
        if any(
            s in detail
            for s in (
                "out of memory",
                "insufficient memory",
                "cuda_error_out_of_memory",
                "insufficient vram",
            )
        ):
            raise ModelFailure("OOM")
        if "unloaded" in detail or "model is not loaded" in detail:
            raise ModelFailure("MODEL_UNLOADED")
        if response.status_code == 429:
            retry = response.headers.get("retry-after", "0")
            try:
                seconds = (
                    int(retry)
                    if retry.isdigit()
                    else int((parsedate_to_datetime(retry) - datetime.now(UTC)).total_seconds()) + 1
                )
            except (TypeError, ValueError, OverflowError):
                seconds = 0
            raise ModelFailure("RATE_LIMIT", True, max(0, min(seconds, 86400)))
        if response.status_code == 503 and (method == "GET" or "server busy" in detail):
            raise ModelFailure("TEMPORARY_SERVER", True)
        if response.status_code >= 500 and method == "POST":
            raise ModelFailure("UNKNOWN_INFERENCE")
    if response.status_code == 404:
        raise ModelFailure("ENDPOINT_NOT_FOUND")
    if response.is_error:
        raise ModelFailure("MODEL_ERROR")
    try:
        data = response.json()
    except ValueError as error:
        raise ModelFailure("INVALID_RESPONSE") from error
    if not isinstance(data, dict):
        raise ModelFailure("INVALID_RESPONSE")
    return data


def native_model(client: httpx.Client, settings: dict) -> dict:
    unknown = {"loaded": "unknown", "vision_capability": "unknown"}
    native = settings.get("native_url")
    base = settings["base_url"]
    if not native:
        if not base.endswith("/v1"):
            return unknown
        native = base.removesuffix("/v1") + "/api/v1"
    try:
        rows = request_json(client, "GET", native + "/models").get("models")
    except ModelFailure:
        return unknown
    if not isinstance(rows, list):
        return unknown
    for row in rows:
        if not isinstance(row, dict):
            continue
        instances = row.get("loaded_instances")
        ids = (
            [i.get("id") for i in instances if isinstance(i, dict)]
            if isinstance(instances, list)
            else []
        )
        if settings["model"] not in [row.get("key"), *ids]:
            continue
        capabilities = row.get("capabilities") or {}
        if not isinstance(capabilities, dict):
            capabilities = {}
        capability = capabilities.get("vision")
        reasoning = capabilities.get("reasoning") or {}
        options = reasoning.get("allowed_options") if isinstance(reasoning, dict) else None
        return {
            "supports_reasoning_off": isinstance(options, list) and "off" in options,
            "loaded": ("yes" if ids else "no") if isinstance(instances, list) else "unknown",
            "vision_capability": ("yes" if capability else "no")
            if isinstance(capability, bool)
            else "unknown",
        }
    return unknown


def infer(client: httpx.Client, settings: dict, inputs: dict, prompt: str, lost: Event) -> dict:
    policy = inputs.get("policy", {})
    payload = {
        "model": settings["model"],
        "temperature": policy.get("temperature", 0.1),
        "max_tokens": policy.get("max_tokens", 1024),
        "messages": [
            {
                "role": "user",
                "content": [
                    {"type": "text", "text": prompt},
                    {"type": "image_url", "image_url": {"url": image_url(inputs)}},
                ],
            }
        ],
    }
    if settings.get("reasoning_off"):
        payload["reasoning_effort"] = "none"
        payload["chat_template_kwargs"] = {"enable_thinking": False}
    if lost.is_set():
        raise InterruptedError
    return request_json(
        client,
        "POST",
        settings["base_url"] + "/chat/completions",
        timeout=httpx.Timeout(settings["timeout"], connect=5),
        json=payload,
    )


def completion_text(reply: dict) -> str:
    choices = reply.get("choices")
    if not isinstance(choices, list) or not choices or not isinstance(choices[0], dict):
        raise ModelFailure("INVALID_RESPONSE")
    choice = choices[0]
    if choice.get("finish_reason") == "length":
        raise ModelFailure("OUTPUT_TRUNCATED")
    message = choice.get("message")
    text = message.get("content") if isinstance(message, dict) else None
    if choice.get("finish_reason") != "stop" or not isinstance(text, str) or not text.strip():
        raise ModelFailure("INVALID_RESPONSE")
    return text.strip()


def run_model_request(api: httpx.Client, attempt: dict, lost: Event) -> dict:
    response = api.get(
        "/internal/attempts/" + attempt["attempt_id"] + "/lm-settings",
        headers={"X-Lease-Token": attempt["lease_token"]},
    )
    response.raise_for_status()
    settings = response.json()
    headers = {"Authorization": "Bearer " + settings["token"]} if settings.get("token") else {}
    with httpx.Client(headers=headers, timeout=httpx.Timeout(15, connect=5), trust_env=False) as lm:
        start = time.monotonic()
        data = request_json(lm, "GET", settings["base_url"] + "/models")
        rows = data.get("data")
        if not isinstance(rows, list) or any(
            not isinstance(r, dict) or not isinstance(r.get("id"), str) for r in rows
        ):
            raise ModelFailure("INVALID_RESPONSE")
        result = {
            "api": "available",
            "models": [r["id"] for r in rows],
            "latency_ms": round((time.monotonic() - start) * 1000),
            **native_model(lm, settings),
        }
        if attempt["stage"] in {"lm_vision", "lm_caption"}:
            if settings["model"] not in result["models"]:
                raise ModelFailure("MODEL_NOT_FOUND")
            if result["vision_capability"] == "no":
                raise ModelFailure("VISION_UNSUPPORTED")
            inputs = attempt["inputs"]
            settings["reasoning_off"] = (
                bool(result.get("supports_reasoning_off"))
                and inputs.get("policy", {}).get("reasoning") == "off_when_supported"
            )
            if attempt["stage"] == "lm_caption":
                reply = infer(lm, settings, inputs, prompt_for(inputs["policy"]), lost)
                text = completion_text(reply)
                try:
                    caption = validate_caption(text, inputs["policy"])
                except ValueError as error:
                    raise ModelFailure("INVALID_CAPTION") from error
                raw = json.dumps(reply, ensure_ascii=False)
                if len(raw.encode()) > 131072:
                    raise ModelFailure("INVALID_RESPONSE")
                return {
                    "result": {
                        "caption": caption,
                        "reasoning_off_requested": settings["reasoning_off"],
                        "actual_model": reply.get("model") or settings["model"],
                    },
                    "private_response": raw,
                }
            reply = infer(
                lm,
                settings,
                inputs,
                "Describe the visible shapes and colors in one short sentence. /no_think",
                lost,
            )
            result.update(
                {
                    "vision": "verified",
                    "description": completion_text(reply),
                    "actual_model": reply.get("model"),
                    **native_model(lm, settings),
                }
            )
        return {"result": result}
