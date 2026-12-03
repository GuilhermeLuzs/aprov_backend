from __future__ import annotations

from dataclasses import dataclass
from typing import Literal

Hint = Literal["move_left", "move_right", "move_up", "move_down", "closer", "farther"]

CENTER_TOLERANCE = 0.15
MIN_AREA = 0.08
MAX_AREA = 0.85


@dataclass(frozen=True)
class Box:
    x: float
    y: float
    w: float
    h: float

    @property
    def center(self) -> tuple[float, float]:
        return self.x + self.w / 2, self.y + self.h / 2

    @property
    def area(self) -> float:
        return self.w * self.h


@dataclass(frozen=True)
class CenteringResult:
    found: bool
    centered: bool
    hint: Hint | None


def evaluate(box: Box | None) -> CenteringResult:
    if box is None:
        return CenteringResult(found=False, centered=False, hint=None)

    center_x, center_y = box.center
    hint = camera_hint(center_x - 0.5, center_y - 0.5, box.area)
    return CenteringResult(found=True, centered=hint is None, hint=hint)


def camera_hint(offset_x: float, offset_y: float, area: float) -> Hint | None:
    if abs(offset_x) > CENTER_TOLERANCE or abs(offset_y) > CENTER_TOLERANCE:
        if abs(offset_x) >= abs(offset_y):
            return "move_right" if offset_x > 0 else "move_left"
        return "move_down" if offset_y > 0 else "move_up"
    if area < MIN_AREA:
        return "closer"
    if area > MAX_AREA:
        return "farther"
    return None
