"""Vercel serverless function entry point (Python/FastAPI/ASGI).

Exposes the same `skinfit_ai.api.app:create_app` application as the Docker
deployment, mapped to the `app` ASGI variable Vercel expects.
"""

import os
import sys

sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "src"))

from skinfit_ai.api.app import create_app

app = create_app()
