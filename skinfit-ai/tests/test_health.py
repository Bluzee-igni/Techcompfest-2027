"""Tests for the FastAPI application factory and /health smoke endpoint."""

from fastapi.testclient import TestClient

from skinfit_ai.api.app import create_app
from skinfit_ai.config import Settings


def test_health_endpoint_returns_service_metadata() -> None:
    client = TestClient(create_app(Settings()))

    response = client.get("/health")

    assert response.status_code == 200
    assert response.json() == {
        "status": "ok",
        "service": "skinfit-ai",
        "version": "0.1.0",
        "environment": "development",
    }


def test_health_endpoint_reflects_injected_settings() -> None:
    custom_settings = Settings(app_name="skinfit-ai-test", app_env="testing")
    client = TestClient(create_app(custom_settings))

    response = client.get("/health")

    assert response.status_code == 200
    assert response.json() == {
        "status": "ok",
        "service": "skinfit-ai-test",
        "version": "0.1.0",
        "environment": "testing",
    }
