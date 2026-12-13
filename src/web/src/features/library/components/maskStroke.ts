import type { PixelSize } from './cropFrame';

export type MaskPoint = [number, number];

// The swept brush touches the bitmap if its center ever comes within one radius of the rectangle.
export function brushReachesImage(
  from: MaskPoint,
  to: MaskPoint,
  [width, height]: PixelSize,
  diameter: number,
) {
  const dx = to[0] - from[0];
  const dy = to[1] - from[1];
  function overlaps(t: number) {
    if (!(t >= 0 && t <= 1)) {
      return false;
    }
    const x = from[0] + t * dx;
    const y = from[1] + t * dy;
    return Math.hypot(Math.max(0, -x, x - width), Math.max(0, -y, y - height)) < diameter / 2;
  }
  if (overlaps(0) || overlaps(1)) {
    return true;
  }
  const lengthSquared = dx * dx + dy * dy;
  if (!lengthSquared) {
    return false;
  }
  // Between crossings of the side coordinates, the closest feature is a side or a corner.
  const sidesX = [0, width],
    sidesY = [0, height];
  if (
    (dx && sidesX.some((x) => overlaps((x - from[0]) / dx))) ||
    (dy && sidesY.some((y) => overlaps((y - from[1]) / dy)))
  ) {
    return true;
  }
  return sidesX.some((x) =>
    sidesY.some((y) => overlaps(((x - from[0]) * dx + (y - from[1]) * dy) / lengthSquared)),
  );
}
