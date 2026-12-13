import pytest

from worker.integrations.caption_prompt import prompt_for, validate_caption

POLICY = {
    "revision": "caption-v1",
    "goal": "character",
    "language": "en",
    "format": "sentence",
    "detail": "short",
    "trigger": "abc",
}


def test_policies_and_trigger_deduplication():
    assert "garment" in prompt_for({**POLICY, "goal": "clothing"})
    assert "palette" in prompt_for({**POLICY, "goal": "style"})
    assert validate_caption("abc, ABC yellow coat.", POLICY) == "abc, yellow coat."
    assert validate_caption("Жёлтое пальто.", {**POLICY, "language": "ru"}) == "abc, Жёлтое пальто."


@pytest.mark.parametrize(
    "text",
    ["", "<think>thinking</think>", "**Yellow** coat", "Жёлтое пальто", "Caption: yellow coat"],
)
def test_invalid_caption_is_rejected(text):
    with pytest.raises(ValueError):
        validate_caption(text, POLICY)
