import re

GOALS = {
    "character": "Describe visible subject, pose, clothing, framing and surroundings.",
    "clothing": "Focus on the visible garment, its shape, wearer and surroundings.",
    "style": "Describe visible medium, palette, composition and stylistic features.",
}


def prompt_for(policy: dict) -> str:
    if policy["revision"] != "caption-v1":
        raise ValueError("Unsupported prompt revision")
    language = {"en": "English", "ru": "Russian"}[policy["language"]]
    detail = {"short": "Keep it brief.", "detailed": "Include distinctive visible details."}[
        policy["detail"]
    ]
    form = {"tags": "Use comma-separated tags.", "sentence": "Use natural sentences."}[
        policy["format"]
    ]
    return (
        f"Write only a {language} training caption for this exact final frame. "
        f"{GOALS[policy['goal']]} {detail} {form} Do not invent details. "
        "Return plain text without reasoning, headings or quotes. /no_think"
    )


def validate_caption(text: str, policy: dict) -> str:
    if not text or len(text) > 4000 or re.search(r"[<>`#*]|^[-•]|\n\s*\n", text):
        raise ValueError("Invalid caption formatting")
    trigger = policy["trigger"]
    if trigger:
        text = re.sub(r"(?<!\w)" + re.escape(trigger) + r"(?!\w)", "", text, flags=re.IGNORECASE)
    text = " ".join(text.split()).strip(" ,;:")
    cyrillic = bool(re.search("[а-яёА-ЯЁ]", text))
    if policy["language"] == "ru" and not cyrillic:
        raise ValueError("Unexpected caption language")
    if policy["language"] == "en" and (cyrillic or not re.search("[A-Za-z]", text)):
        raise ValueError("Unexpected caption language")
    if len(text) < 3 or re.match(r"^(here is|here's|caption:|analysis:|подпись:)", text, re.I):
        raise ValueError("Invalid caption content")
    return f"{trigger}, {text}" if trigger else text
