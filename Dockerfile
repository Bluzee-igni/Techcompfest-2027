FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    PYTHONPATH=/app/src \
    PORT=8001

WORKDIR /app

COPY pyproject.toml README.md ./
COPY src ./src

RUN pip install --no-cache-dir . \
    && useradd --create-home --uid 10001 appuser \
    && chown -R appuser:appuser /app

USER appuser

EXPOSE 8001

HEALTHCHECK --interval=10s --timeout=5s --retries=5 --start-period=20s \
    CMD-SHELL python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:${PORT:-8001}/ready', timeout=4)"

CMD ["sh", "-c", "uvicorn skinfit_ai.api.app:create_app --factory --host 0.0.0.0 --port \"${PORT:-8001}\""]
