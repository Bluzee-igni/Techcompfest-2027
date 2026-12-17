"""Tests for application configuration validation and environment loading."""

import pytest
from pydantic import ValidationError

from skinfit_ai.config import Settings, get_settings


def test_settings_loads_prefixed_env_and_normalizes_log_level(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setenv("SKINFIT_AI_APP_ENV", "testing")
    monkeypatch.setenv("SKINFIT_AI_PORT", "9005")
    monkeypatch.setenv("SKINFIT_AI_LOG_LEVEL", "debug")

    settings = get_settings()

    assert settings.app_env == "testing"
    assert settings.port == 9005
    assert settings.log_level == "DEBUG"


@pytest.mark.parametrize("invalid_port", [0, -1, 65536])
def test_settings_rejects_invalid_port_range(invalid_port: int) -> None:
    with pytest.raises(ValidationError):
        Settings(port=invalid_port)


def test_settings_rejects_unknown_environment(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setenv("SKINFIT_AI_APP_ENV", "staging-typo")

    with pytest.raises(ValidationError):
        get_settings()


def test_settings_loads_and_masks_valid_service_token(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    raw_token = "internal-laravel-python-token-2026"
    monkeypatch.setenv("SKINFIT_AI_SERVICE_TOKEN", raw_token)

    settings = get_settings()

    assert settings.service_token is not None
    assert settings.service_token.get_secret_value() == raw_token
    assert raw_token not in repr(settings)


@pytest.mark.parametrize(
    "invalid_token",
    [
        "",
        "   ",
        "short-token-123",
        "a" * 31,
        "token with spaces 1234567890123456",
        " leading-space-token-123456789012",
    ],
)
def test_settings_rejects_malformed_or_weak_service_token(
    monkeypatch: pytest.MonkeyPatch,
    invalid_token: str,
) -> None:
    monkeypatch.setenv("SKINFIT_AI_SERVICE_TOKEN", invalid_token)

    with pytest.raises(ValidationError):
        get_settings()


def test_settings_requires_service_token_in_production(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setenv("SKINFIT_AI_APP_ENV", "production")
    monkeypatch.delenv("SKINFIT_AI_SERVICE_TOKEN", raising=False)

    with pytest.raises(ValidationError):
        get_settings()


def test_settings_accepts_production_when_valid_32_char_service_token_present(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    exact_32_char_token = "p" * 32
    monkeypatch.setenv("SKINFIT_AI_APP_ENV", "production")
    monkeypatch.setenv("SKINFIT_AI_SERVICE_TOKEN", exact_32_char_token)

    settings = get_settings()

    assert settings.app_env == "production"
    assert settings.service_token is not None
    assert settings.service_token.get_secret_value() == exact_32_char_token
