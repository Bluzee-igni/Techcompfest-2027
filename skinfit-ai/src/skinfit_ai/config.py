"""Stateless application configuration for skinfit-ai."""

from typing import Literal, Self

from pydantic import Field, SecretStr, field_validator, model_validator
from pydantic_settings import BaseSettings, SettingsConfigDict

AppEnvironment = Literal["development", "testing", "production"]
LogLevel = Literal["DEBUG", "INFO", "WARNING", "ERROR", "CRITICAL"]

MIN_SERVICE_TOKEN_LENGTH = 32


class Settings(BaseSettings):
    """Runtime settings loaded from SKINFIT_AI_* environment variables."""

    model_config = SettingsConfigDict(
        env_prefix="SKINFIT_AI_",
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore",
        frozen=True,
    )

    app_name: str = "skinfit-ai"
    app_env: AppEnvironment = "development"
    host: str = "127.0.0.1"
    port: int = Field(default=8001, ge=1, le=65535)
    log_level: LogLevel = "INFO"
    service_token: SecretStr | None = None

    @field_validator("log_level", mode="before")
    @classmethod
    def _normalize_log_level(cls, value: object) -> object:
        if isinstance(value, str):
            return value.strip().upper()
        return value

    @field_validator("service_token", mode="after")
    @classmethod
    def _validate_service_token(cls, value: SecretStr | None) -> SecretStr | None:
        if value is None:
            return None
        secret = value.get_secret_value()
        if not secret or any(ch.isspace() for ch in secret):
            raise ValueError("service_token must not be empty or contain whitespace")
        if len(secret) < MIN_SERVICE_TOKEN_LENGTH:
            raise ValueError(
                f"service_token must be at least {MIN_SERVICE_TOKEN_LENGTH} characters"
            )
        return value

    @model_validator(mode="after")
    def _require_service_token_in_production(self) -> Self:
        if self.app_env == "production" and self.service_token is None:
            raise ValueError("service_token is required when app_env is 'production'")
        return self


def get_settings() -> Settings:
    """Construct a fresh Settings instance from the current environment."""
    return Settings()
