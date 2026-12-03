from __future__ import annotations

import hmac
import io
import logging
import os

import numpy as np
from fastapi import FastAPI, File, Form, Header, HTTPException, UploadFile
from PIL import Image, ImageOps, UnidentifiedImageError
from pydantic import BaseModel

from .centering import Box, Hint, evaluate
from .detector import ProductDetector, Target

logging.basicConfig(level=logging.INFO)

MAX_SIDE = 640
MAX_UPLOAD_BYTES = 2 * 1024 * 1024
MAX_LABEL_LENGTH = 40
SERVICE_KEY = os.environ.get("CV_SERVICE_KEY", "")

app = FastAPI(title="APROV câmera guiada", docs_url=None, redoc_url=None, openapi_url=None)

detector = ProductDetector()


class Analysis(BaseModel):
    found: bool
    centered: bool
    hint: Hint | None
    box: tuple[float, float, float, float] | None
    label: str | None


@app.get("/health")
def health() -> dict[str, object]:
    return {"ok": True, "mediapipe": detector.uses_mediapipe}


@app.post("/analyze", response_model=Analysis)
async def analyze(
    image: UploadFile = File(...),
    track_label: str | None = Form(default=None),
    track_box: str | None = Form(default=None),
    x_cv_key: str = Header(default=""),
) -> Analysis:
    if not SERVICE_KEY or not hmac.compare_digest(x_cv_key, SERVICE_KEY):
        raise HTTPException(status_code=401, detail="Chave inválida.")

    data = await image.read(MAX_UPLOAD_BYTES + 1)
    if not data:
        raise HTTPException(status_code=400, detail="Imagem vazia.")
    if len(data) > MAX_UPLOAD_BYTES:
        raise HTTPException(status_code=413, detail="Imagem grande demais.")

    detection = detector.detect(decode(data), parse_target(track_label, track_box))
    result = evaluate(detection.box if detection else None)
    box = detection.box if detection else None

    return Analysis(
        found=result.found,
        centered=result.centered,
        hint=result.hint,
        box=(round(box.x, 4), round(box.y, 4), round(box.w, 4), round(box.h, 4)) if box else None,
        label=detection.label if detection else None,
    )


def parse_target(label: str | None, box: str | None) -> Target | None:
    if not label or not box or len(label) > MAX_LABEL_LENGTH:
        return None
    try:
        x, y, w, h = (float(part) for part in box.split(","))
    except ValueError:
        return None
    if not all(0.0 <= value <= 1.0 for value in (x, y, w, h)) or w <= 0 or h <= 0:
        return None
    return Target(label=label, box=Box(x=x, y=y, w=w, h=h))


def decode(data: bytes) -> np.ndarray:
    try:
        picture = ImageOps.exif_transpose(Image.open(io.BytesIO(data))).convert("RGB")
    except (UnidentifiedImageError, OSError) as error:
        raise HTTPException(status_code=400, detail="Não foi possível ler a imagem.") from error

    picture.thumbnail((MAX_SIDE, MAX_SIDE))
    return np.asarray(picture)
