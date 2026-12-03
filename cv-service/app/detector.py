from __future__ import annotations

import logging
from dataclasses import dataclass
from pathlib import Path

import cv2
import numpy as np

from .centering import Box

log = logging.getLogger(__name__)

MODEL_PATH = Path(__file__).resolve().parent.parent / "models" / "efficientdet_lite0.tflite"

IGNORED_LABELS = {"person", "dining table", "bed", "couch", "chair", "bench", "toilet"}

MIN_SCORE = 0.35
MAX_RESULTS = 8
MIN_BOX_AREA = 0.02
MAX_TOUCHED_EDGES = 2
EDGE_MARGIN = 0.01
FALLBACK_SCORE = 0.3
MAX_TRACK_DISTANCE = 0.5
MAX_TRACK_SCALE = 3.0


@dataclass(frozen=True)
class Detection:
    box: Box
    score: float
    label: str | None


@dataclass(frozen=True)
class Target:
    label: str
    box: Box


class ProductDetector:
    def __init__(self, model_path: Path = MODEL_PATH) -> None:
        self._object_detector = self._load_object_detector(model_path)

    @property
    def uses_mediapipe(self) -> bool:
        return self._object_detector is not None

    def detect(self, rgb: np.ndarray, target: Target | None = None) -> Detection | None:
        candidates = self._detect_with_mediapipe(rgb) if self._object_detector else []

        if target is not None:
            return follow(target, candidates)

        if candidates:
            return max(candidates, key=lambda candidate: candidate.score * candidate.box.area**0.5)
        return self._detect_largest_contour(rgb)

    @staticmethod
    def _load_object_detector(model_path: Path):
        if not model_path.exists():
            log.warning("Modelo %s não encontrado; usando só o OpenCV.", model_path)
            return None
        try:
            from mediapipe.tasks import python as mp_python
            from mediapipe.tasks.python import vision

            options = vision.ObjectDetectorOptions(
                base_options=mp_python.BaseOptions(model_asset_path=str(model_path)),
                score_threshold=MIN_SCORE,
                max_results=MAX_RESULTS,
            )
            return vision.ObjectDetector.create_from_options(options)
        except Exception:
            log.exception("Falha ao carregar o MediaPipe; usando só o OpenCV.")
            return None

    def _detect_with_mediapipe(self, rgb: np.ndarray) -> list[Detection]:
        import mediapipe as mp

        height, width = rgb.shape[:2]
        image = mp.Image(image_format=mp.ImageFormat.SRGB, data=np.ascontiguousarray(rgb))
        result = self._object_detector.detect(image)

        found: list[Detection] = []
        for detection in result.detections:
            category = detection.categories[0]
            label = category.category_name or ""
            if not label or label in IGNORED_LABELS:
                continue
            bounds = detection.bounding_box
            box = clamp_box(
                bounds.origin_x / width, bounds.origin_y / height, bounds.width / width, bounds.height / height
            )
            if box.area < MIN_BOX_AREA:
                continue
            found.append(Detection(box=box, score=round(category.score, 3), label=label))
        return found

    @staticmethod
    def _detect_largest_contour(rgb: np.ndarray) -> Detection | None:
        height, width = rgb.shape[:2]
        gray = cv2.GaussianBlur(cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY), (5, 5), 0)

        median = float(np.median(gray))
        edges = cv2.Canny(gray, int(max(0, 0.66 * median)), int(min(255, 1.33 * median)))
        edges = cv2.dilate(edges, np.ones((5, 5), np.uint8), iterations=2)
        edges = cv2.morphologyEx(edges, cv2.MORPH_CLOSE, np.ones((15, 15), np.uint8))

        contours, _ = cv2.findContours(edges, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)

        best: Box | None = None
        best_area = 0.0
        for contour in contours:
            x, y, w, h = cv2.boundingRect(contour)
            box = clamp_box(x / width, y / height, w / width, h / height)
            if box.area < MIN_BOX_AREA or touched_edges(box) > MAX_TOUCHED_EDGES:
                continue
            area = cv2.contourArea(contour) / (width * height)
            if area > best_area:
                best_area = area
                best = box

        return Detection(box=best, score=FALLBACK_SCORE, label=None) if best else None


def follow(target: Target, candidates: list[Detection]) -> Detection | None:
    target_x, target_y = target.box.center
    best: Detection | None = None
    best_distance = MAX_TRACK_DISTANCE
    for candidate in candidates:
        if candidate.label != target.label:
            continue
        scale = candidate.box.area / max(target.box.area, 1e-6)
        if scale > MAX_TRACK_SCALE or scale < 1 / MAX_TRACK_SCALE:
            continue
        center_x, center_y = candidate.box.center
        distance = ((center_x - target_x) ** 2 + (center_y - target_y) ** 2) ** 0.5
        if distance <= best_distance:
            best_distance = distance
            best = candidate
    return best


def clamp_box(x: float, y: float, w: float, h: float) -> Box:
    left, top = max(0.0, x), max(0.0, y)
    right, bottom = min(1.0, x + w), min(1.0, y + h)
    return Box(x=left, y=top, w=max(0.0, right - left), h=max(0.0, bottom - top))


def touched_edges(box: Box) -> int:
    return sum(
        (
            box.x <= EDGE_MARGIN,
            box.y <= EDGE_MARGIN,
            box.x + box.w >= 1 - EDGE_MARGIN,
            box.y + box.h >= 1 - EDGE_MARGIN,
        )
    )
