export type PixelSize = [number, number];
export type PixelRect = [number, number, number, number];
export type SavedGeometry = {
  kind: string;
  key: string;
  canvas: PixelSize;
  crop_px: PixelRect;
  protection_revision_id: string;
  frame_rect?: PixelRect;
  retained?: PixelSize;
  offset?: PixelSize;
};

export type GeometryOption = SavedGeometry & {
  source: PixelSize;
  retained: PixelSize;
  offset: PixelSize;
  protected: PixelRect;
  allowed_directions: Record<string, boolean>;
  generated_area_ratio: number;
};

export function containsProtection([x, y, w, h]: PixelRect, [left, top, right, bottom]: PixelRect) {
  return x <= left && y <= top && x + w >= right && y + h >= bottom;
}

export function cropProtectionIssue(
  rect: PixelRect,
  mask: PixelRect | null,
  protection: PixelRect | null,
) {
  if (!protection || containsProtection(rect, protection)) {
    return null;
  }
  const marginOnly = !!mask && containsProtection(rect, mask);
  const [left, top, right, bottom] = marginOnly || !mask ? protection : mask;
  const [x, y, w, h] = rect;
  const excess = [x - left, y - top, right - (x + w), bottom - (y + h)];
  const sides = ['слева', 'сверху', 'справа', 'снизу'].flatMap((side, i) =>
    excess[i]! > 0 ? [side + ' на ' + excess[i] + ' пикс.'] : [],
  );
  const where = new Intl.ListFormat('ru').format(sides);
  if (marginOnly) {
    return {
      kind: 'margin' as const,
      title: 'Защитный запас выходит за рамку',
      text: 'Весь силуэт в кадре. Защитный запас выступает ' + where,
    };
  }
  return {
    kind: 'mask' as const,
    title: mask ? 'Рамка срезает маску' : 'Проверьте границы защиты',
    text: (mask ? 'Маска выходит за рамку ' : 'Защищённая область выходит за рамку ') + where,
  };
}

export function positionInSource(
  source: PixelSize,
  x: number,
  y: number,
  w: number,
  h: number,
  extend = false,
): PixelRect {
  if (extend) {
    return [
      Math.max(1 - w, Math.min(source[0] - 1, Math.round(x))),
      Math.max(1 - h, Math.min(source[1] - 1, Math.round(y))),
      w,
      h,
    ];
  }
  return [
    Math.max(0, Math.min(source[0] - w, Math.round(x))),
    Math.max(0, Math.min(source[1] - h, Math.round(y))),
    w,
    h,
  ];
}

// A whole number of these units preserves the exact aspect ratio on the pixel grid.
export function aspectUnit([width, height]: PixelSize): PixelSize {
  let a = width,
    b = height;
  while (b) {
    [a, b] = [b, a % b];
  }
  return [width / a, height / a];
}

export type Corner = 'nw' | 'ne' | 'se' | 'sw';

export function profileTarget(size: PixelSize, multiple = 1): PixelSize {
  const align = (n: number) =>
    multiple * Math.max(1, Math.min(Math.floor(8192 / multiple), Math.round(n / multiple)));
  return [align(size[0]), align(size[1])];
}

export function cropSizeUnit(target: PixelSize, multiple = 1): PixelSize {
  const [w, h] = aspectUnit(target);
  return [w * multiple, h * multiple];
}

// Project the pointer movement onto the diagonal. The opposite corner stays fixed.
export function resizeFromCorner(
  source: PixelSize,
  start: PixelRect,
  target: PixelSize,
  corner: Corner,
  dx: number,
  dy: number,
  extend = false,
  multiple = 1,
): PixelRect {
  const [x, y, w, h] = start;
  const [ux, uy] = aspectUnit(target);
  const sx = corner.endsWith('w') ? -1 : 1;
  const sy = corner.startsWith('n') ? -1 : 1;
  const anchorX = sx === 1 ? x : x + w;
  const anchorY = sy === 1 ? y : y + h;
  const roomX = sx === 1 ? source[0] - anchorX : anchorX;
  const roomY = sy === 1 ? source[1] - anchorY : anchorY;
  const maxSteps = extend
    ? Math.floor(100000000 / Math.max(ux, uy))
    : Math.floor(Math.min(roomX / ux, roomY / uy));
  const minSteps = extend
    ? Math.max(
        target[0] / ux,
        Math.ceil((sx === 1 ? 1 - anchorX : anchorX - source[0] + 1) / ux),
        Math.ceil((sy === 1 ? 1 - anchorY : anchorY - source[1] + 1) / uy),
      )
    : target[0] / ux;
  const delta = (dx * sx * ux + dy * sy * uy) / (ux * ux + uy * uy);
  const desired = w / ux + delta;
  const min = Math.ceil(minSteps / multiple) * multiple;
  const max = Math.floor(maxSteps / multiple) * multiple;
  if (max < min) {
    return [...start];
  }
  const steps = Math.max(min, Math.min(max, Math.round(desired / multiple) * multiple));
  const width = steps * ux,
    height = steps * uy;
  return [
    sx === 1 ? anchorX : anchorX - width,
    sy === 1 ? anchorY : anchorY - height,
    width,
    height,
  ];
}
export type CropComposition = { target: PixelSize; rect: PixelRect };
// Match the server's whole-pixel aspect ratio and no-upscale constraint.
export function centeredCrop(source: PixelSize, target: PixelSize, multiple = 1): PixelRect | null {
  if (target.some((n, i) => !Number.isInteger(n) || n < 1 || n > source[i])) {
    return null;
  }
  const [uw, uh] = cropSizeUnit(target, multiple);
  const steps = Math.floor(Math.min(source[0] / uw, source[1] / uh));
  if (steps * uw < target[0]) {
    return null;
  }
  const w = steps * uw,
    h = steps * uh;
  return [Math.floor((source[0] - w) / 2), Math.floor((source[1] - h) / 2), w, h];
}

/** Smallest pixel-aligned crop that includes the protected bounds without upscaling. */
export function fitCropToMask(
  source: PixelSize,
  target: PixelSize,
  bounds: PixelRect,
  extend = false,
  multiple = 1,
): PixelRect | null {
  const [left, top, right, bottom] = bounds;
  if (
    left < 0 ||
    top < 0 ||
    right > source[0] ||
    bottom > source[1] ||
    left >= right ||
    top >= bottom ||
    target.some((n) => !Number.isInteger(n) || n < 1)
  ) {
    return null;
  }
  const [ux, uy] = cropSizeUnit(target, multiple);
  const steps = Math.max(
    Math.ceil(target[0] / ux),
    Math.ceil((right - left) / ux),
    Math.ceil((bottom - top) / uy),
  );
  const w = steps * ux,
    h = steps * uy;
  if (!extend && (w > source[0] || h > source[1])) {
    return null;
  }
  function offset(start: number, end: number, size: number, length: number) {
    const center = Math.round((start + end - size) / 2);
    if (size <= length) {
      return Math.max(0, Math.min(length - size, center));
    }
    if (start === 0 && end < length) {
      return 0;
    }
    if (end === length && start > 0) {
      return length - size;
    }
    return Math.max(length - size, Math.min(0, center));
  }
  return [offset(left, right, w, source[0]), offset(top, bottom, h, source[1]), w, h];
}

export type FrameCrop = { source: PixelSize; target: PixelSize; rect: PixelRect };

export function defaultFrameCrop(
  source: PixelSize,
  profile?: { resolutions: number[]; dimension_multiple: number | null },
): FrameCrop {
  const resolution = profile?.resolutions[0];
  const multiple = profile?.dimension_multiple ?? 1;
  if (resolution && Math.min(...source) >= multiple) {
    const longSide = Math.max(...source);
    const scale = Math.min(
      1,
      resolution / Math.sqrt(source[0] * source[1]),
      8192 / longSide,
      resolution ** 2 / (multiple * longSide),
    );
    const target: PixelSize = [
      Math.max(multiple, Math.floor((source[0] * scale) / multiple) * multiple),
      Math.max(multiple, Math.floor((source[1] * scale) / multiple) * multiple),
    ];
    const rect = centeredCrop(source, target, multiple);
    if (rect) {
      return { source, target, rect };
    }
  }
  const side = Math.max(multiple, Math.floor(Math.min(768, ...source) / multiple) * multiple);
  const target: PixelSize = [side, side];
  return {
    source,
    target,
    rect: centeredCrop(source, target, multiple) ?? enclosingFrame(source, target, multiple),
  };
}
export function collectionFrameCrop(
  source: PixelSize,
  saved: FrameCrop | null,
  profile: Parameters<typeof defaultFrameCrop>[1],
  resolution?: PixelSize | null,
): FrameCrop {
  if (!resolution) {
    return saved ?? defaultFrameCrop(source, profile);
  }
  const multiple = profile?.dimension_multiple ?? 1;
  const target = profileTarget(resolution, multiple);
  if (!saved) {
    const rect: PixelRect = centeredCrop(source, target, multiple) ?? [
      Math.floor((source[0] - target[0]) / 2),
      Math.floor((source[1] - target[1]) / 2),
      ...target,
    ];
    return { source, target, rect };
  }
  if (saved.target.every((side, i) => side === target[i])) {
    return saved;
  }
  const [x, y, w, h] = saved.rect;
  const [uw, uh] = cropSizeUnit(target, multiple);
  const minimum = target[0] / uw;
  const fit = Math.floor(Math.min(source[0] / uw, source[1] / uh));
  const extend = needsOutpaint(source, saved.rect) || fit < minimum;
  const steps = Math.max(
    minimum,
    Math.min(extend ? Infinity : fit, Math.round(Math.sqrt((w * h) / (uw * uh)))),
  );
  const width = steps * uw,
    height = steps * uh;
  const rect = positionInSource(
    source,
    x + (w - width) / 2,
    y + (h - height) / 2,
    width,
    height,
    extend,
  );
  return { source, target, rect };
}

export function needsOutpaint([sw, sh]: PixelSize, [x, y, w, h]: PixelRect) {
  return x < 0 || y < 0 || x + w > sw || y + h > sh;
}

function blockedOutpaintSides(
  [sw, sh]: PixelSize,
  [x, y, w, h]: PixelRect,
  [left, top, right, bottom]: PixelRect,
) {
  const sides: string[] = [];
  if (x < 0 && left === 0) {
    sides.push('слева');
  }
  if (x + w > sw && right === sw) {
    sides.push('справа');
  }
  if (y < 0 && top === 0) {
    sides.push('сверху');
  }
  if (y + h > sh && bottom === sh) {
    sides.push('снизу');
  }
  return sides;
}

// Keep the protected interval in the frame and place new pixels only beyond a free edge.
function nearestAllowedOffset(
  offset: number,
  size: number,
  source: number,
  start: number,
  end: number,
) {
  const min = start === 0 ? 0 : end - size;
  const max = end === source ? source - size : start;
  // The frame must also be long enough to contain the entire protected interval.
  if (size < end - start || min > max) {
    return null;
  }
  return Math.max(min, Math.min(max, offset));
}

export function outpaintEdgeConflict(frame: FrameCrop, protection: PixelRect, multiple = 1) {
  const { source, target, rect } = frame;
  const sides = blockedOutpaintSides(source, rect, protection);
  if (!sides.length) {
    return null;
  }
  const [x, y, w, h] = rect;
  const left = nearestAllowedOffset(x, w, source[0], protection[0], protection[2]);
  const top = nearestAllowedOffset(y, h, source[1], protection[1], protection[3]);
  const shifted: PixelRect | null = left === null || top === null ? null : [left, top, w, h];
  const fitted = fitCropToMask(source, profileTarget(target, multiple), protection, true, multiple);
  const suggestion = [shifted, fitted].find((candidate) => {
    if (!candidate || blockedOutpaintSides(source, candidate, protection).length) {
      return false;
    }
    const placement = framePlacement({ ...frame, rect: candidate });
    return (
      !needsOutpaint(source, candidate) ||
      (placement.generated > 0 && !placement.retained.includes(0))
    );
  });
  return { sides, suggestion };
}

/** Largest editor margin that keeps both the crop and all requested expansion directions valid. */
export function marginForOutpaint({ rect, source }: FrameCrop, bounds: PixelRect) {
  const [x, y, w, h] = rect;
  const [sw, sh] = source;
  const [l, t, r, b] = bounds;
  function room(cropEdge: number, silhouetteEdge: number) {
    // At a flush edge the padded mask is clipped to the source. An extended edge needs a clear pixel.
    if (cropEdge === 0) {
      return Infinity;
    }
    return silhouetteEdge - (cropEdge < 0 ? 1 : cropEdge);
  }
  const pixels = Math.min(
    room(x, l),
    room(y, t),
    room(sw - x - w, sw - r),
    room(sh - y - h, sh - b),
  );
  if (pixels < 0 || !Number.isFinite(pixels)) {
    return null;
  }
  const shorter = Math.min(sw, sh);
  const steps = Math.min(500, Math.floor((pixels * 1000) / shorter));
  const margin = steps / 1000;
  return Math.ceil(margin * shorter) <= pixels ? margin : (steps - 1) / 1000;
}

// The smallest frame at the chosen ratio that retains the entire source.
export function enclosingFrame(source: PixelSize, target: PixelSize, multiple = 1): PixelRect {
  const [uw, uh] = cropSizeUnit(target, multiple);
  const steps = Math.ceil(Math.max(source[0] / uw, source[1] / uh, target[0] / uw));
  const w = uw * steps,
    h = uh * steps;
  return [Math.floor((source[0] - w) / 2), Math.floor((source[1] - h) / 2), w, h];
}

export function frameViewBox(source: PixelSize, [x, y, w, h]: PixelRect, padding = 0): PixelRect {
  const left = Math.min(0, x),
    top = Math.min(0, y);
  const width = Math.max(source[0], x + w) - left,
    height = Math.max(source[1], y + h) - top;
  const pad = Math.max(width, height) * padding;
  return [left - pad, top - pad, width + 2 * pad, height + 2 * pad];
}

export function framePlacement({ source, rect, target }: FrameCrop) {
  const [x, y, w, h] = rect;
  const left = Math.max(0, x),
    top = Math.max(0, y);
  const crop_px: PixelRect = [
    left,
    top,
    Math.min(source[0], x + w) - left,
    Math.min(source[1], y + h) - top,
  ];
  const scale = target[0] / w;
  const retained: PixelSize = [Math.round(crop_px[2] * scale), Math.round(crop_px[3] * scale)];
  const offset: PixelSize = [
    Math.min(target[0] - retained[0], Math.round((left - x) * scale)),
    Math.min(target[1] - retained[1], Math.round((top - y) * scale)),
  ];
  return {
    source,
    canvas: target,
    crop_px,
    retained,
    offset,
    generated: 1 - (retained[0] * retained[1]) / (target[0] * target[1]),
  };
}
