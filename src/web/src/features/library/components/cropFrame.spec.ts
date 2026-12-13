import { describe, expect, it } from 'vitest';
import {
  collectionFrameCrop,
  enclosingFrame,
  defaultFrameCrop,
  cropProtectionIssue,
  outpaintEdgeConflict,
  marginForOutpaint,
  framePlacement,
  positionInSource,
  profileTarget,
  centeredCrop,
  fitCropToMask,
  resizeFromCorner,
  type PixelRect,
  type PixelSize,
  type Corner,
} from './cropFrame';

const source: PixelSize = [1600, 1000],
  target: PixelSize = [480, 270];
const start: PixelRect = [160, 140, 1280, 720];
it('applies one canvas to different sources and keeps the individual composition in free mode', () => {
  const profile = { resolutions: [1024], dimension_multiple: 32 };
  const saved = { source, target, rect: start };
  const fixed: PixelSize = [640, 960];
  const portrait = collectionFrameCrop(source, saved, profile, fixed);
  expect(portrait.target).toEqual(fixed);
  expect(portrait.rect).toEqual([480, 20, 640, 960]);
  expect(collectionFrameCrop(source, portrait, profile, fixed)).toBe(portrait);
  expect(collectionFrameCrop(source, saved, profile, null)).toBe(saved);
  const small = collectionFrameCrop([200, 300], null, profile, fixed);
  expect(small.target).toEqual(fixed);
  expect(small.rect).toEqual([-220, -330, 640, 960]);
  expect(collectionFrameCrop([1600, 900], null, profile, fixed).rect).toEqual([480, -30, 640, 960]);
  expect(collectionFrameCrop(source, null, profile, [639, 958]).target).toEqual(fixed);
  expect(collectionFrameCrop(source, null, profile, null)).toEqual(
    defaultFrameCrop(source, profile),
  );
});
it('uses the profile area and pixel step for a new frame without enlarging the source', () => {
  const mini = { resolutions: [1024], dimension_multiple: 32 };
  expect(defaultFrameCrop([1600, 1000], mini).target).toEqual([1280, 800]);
  expect(defaultFrameCrop([640, 480], mini).target).toEqual([640, 480]);
  expect(
    defaultFrameCrop([1600, 1000], { resolutions: [512], dimension_multiple: 16 }).target,
  ).toEqual([640, 400]);
  expect(defaultFrameCrop([1600, 1000]).target).toEqual([768, 768]);
});
describe('resizeFromCorner', () => {
  it.each(['nw', 'ne', 'sw', 'se'] as Corner[])(
    'follows the pointer and snaps both sides to a profile step at %s',
    (corner) => {
      const canvas: PixelSize = [640, 384];
      const source: PixelSize = [1920, 1080];
      const initial: PixelRect = [200, 144, 960, 576];
      const west = corner.endsWith('w'),
        north = corner.startsWith('n');
      for (const direction of [-1, 1]) {
        const dx = (west ? -95 : 95) * direction,
          dy = (north ? -57 : 57) * direction;
        const [x, y, w, h] = resizeFromCorner(source, initial, canvas, corner, dx, dy, false, 32);
        expect([w, h]).toEqual([960 + direction * 160, 576 + direction * 96]);
        expect(west ? x + w : x).toBe(west ? 1160 : 200);
        expect(north ? y + h : y).toBe(north ? 720 : 144);
      }
    },
  );
  it('respects the maximum available space, minimum output and active profile on every resize', () => {
    const source: PixelSize = [1001, 1001],
      initial: PixelRect = [7, 7, 704, 704],
      target: PixelSize = [640, 640];
    const drag = (distance: number, step: number) =>
      resizeFromCorner(source, initial, target, 'se', distance, distance, false, step)[2];
    expect([drag(12, 1), drag(12, 16), drag(12, 32)]).toEqual([716, 720, 704]);
    expect([drag(5000, 32), drag(-5000, 32)]).toEqual([992, 640]);
    expect(profileTarget([1001, 735], 32)).toEqual([992, 736]);
    expect(profileTarget([1, 10000], 32)).toEqual([32, 8192]);
    expect(
      defaultFrameCrop([14, 18], { resolutions: [1024], dimension_multiple: 32 }).target,
    ).toEqual([32, 32]);
    expect(centeredCrop(source, target, 32)?.slice(2)).toEqual([992, 992]);
    expect(enclosingFrame(source, target, 32).slice(2)).toEqual([1024, 1024]);
    expect(fitCropToMask(source, target, [20, 10, 720, 660], false, 32)?.slice(2)).toEqual([
      704, 704,
    ]);
  });
  it.each([
    ['nw', 160, 90, [320, 230, 1120, 630]],
    ['ne', -160, 90, [160, 230, 1120, 630]],
    ['sw', 160, -90, [320, 140, 1120, 630]],
    ['se', -160, -90, [160, 140, 1120, 630]],
  ] as [Corner, number, number, PixelRect][])(
    'fixes the opposite corner when dragging %s',
    (corner, dx, dy, expected) => {
      expect(resizeFromCorner(source, start, target, corner, dx, dy)).toEqual(expected);
    },
  );
  it('stops at the output resolution when the pointer crosses the anchor', () => {
    expect(resizeFromCorner(source, start, target, 'nw', 2000, 2000)).toEqual([960, 590, 480, 270]);
  });
  it('clamps a non-diagonal drag to the source on the aspect-ratio grid', () => {
    expect(resizeFromCorner(source, start, target, 'se', 2000, 0)).toEqual([160, 140, 1440, 810]);
  });
  it('preserves portrait proportions and a noncentral anchor', () => {
    expect(resizeFromCorner([960, 1200], [64, 100, 640, 1024], [320, 512], 'sw', -80, 128)).toEqual(
      [19, 100, 685, 1096],
    );
  });
});

describe('centeredCrop', () => {
  it('centers a whole-pixel crop on a normalized source before a mask exists', () => {
    expect(centeredCrop([1001, 801], [320, 180])).toEqual([4, 121, 992, 558]);
    expect(centeredCrop([400, 700], [200, 350])).toEqual([0, 0, 400, 700]);
  });
  it('returns no frame for invalid or oversized output dimensions', () => {
    expect(centeredCrop([400, 300], [128, 301])).toBeNull();
    expect(centeredCrop([400, 300], [0, 128])).toBeNull();
  });
});

describe('fitCropToMask', () => {
  it('uses the smallest whole ratio unit that covers the padded silhouette', () => {
    expect(fitCropToMask([1200, 900], [160, 90], [803, 101, 990, 352])).toEqual([
      673, 101, 448, 252,
    ]);
  });
  it('keeps the output resolution and shifts the crop inside the source at its edges', () => {
    expect(fitCropToMask([1600, 1200], [768, 512], [1500, 1170, 1600, 1200])).toEqual([
      832, 688, 768, 512,
    ]);
    expect(fitCropToMask([100, 100], [32, 32], [0, 0, 1, 1])).toEqual([0, 0, 32, 32]);
  });
  it('handles portrait targets and rejects impossible or empty bounds', () => {
    expect(fitCropToMask([640, 800], [128, 256], [100, 10, 400, 700])).toEqual([78, 10, 345, 690]);
    expect(fitCropToMask([640, 800], [128, 256], [0, 0, 640, 700])).toBeNull();
    expect(fitCropToMask([640, 800], [128, 256], [2, 2, 2, 3])).toBeNull();
  });
});

describe('expanded source frames', () => {
  it('keeps the entire portrait in a square and maps only the missing columns to new background', () => {
    const source: PixelSize = [640, 1024],
      target: PixelSize = [512, 512];
    const rect = enclosingFrame(source, target);
    expect(rect).toEqual([-192, 0, 1024, 1024]);
    expect(framePlacement({ source, target, rect })).toMatchObject({
      crop_px: [0, 0, 640, 1024],
      retained: [320, 512],
      offset: [96, 0],
    });
    expect(fitCropToMask(source, target, [0, 0, 620, 1024], true)).toEqual([0, 0, 1024, 1024]);
  });
  it('retains the chosen intersection when moving and resizing across source edges', () => {
    const source: PixelSize = [640, 800],
      target: PixelSize = [320, 320];
    const rect = resizeFromCorner(source, [0, 0, 640, 640], target, 'nw', -160, -160, true);
    expect(rect).toEqual([-160, -160, 800, 800]);
    expect(framePlacement({ source, target, rect })).toMatchObject({
      crop_px: [0, 0, 640, 640],
      retained: [256, 256],
      offset: [64, 64],
    });
    expect(positionInSource(source, 900, -900, 640, 640, true)).toEqual([639, -639, 640, 640]);
  });
});

describe('placing an outpaint frame at protected edges', () => {
  const source: PixelSize = [480, 640],
    target: PixelSize = [256, 256];
  const frame = { source, target, rect: [-80, 0, 640, 640] as PixelRect };
  it('moves a square to the free side, keeping its size and vertical composition', () => {
    expect(outpaintEdgeConflict(frame, [0, 100, 430, 600])).toEqual({
      sides: ['слева'],
      suggestion: [0, 0, 640, 640],
    });
    expect(outpaintEdgeConflict(frame, [1, 100, 430, 600])).toBeNull();
  });
  it('moves both affected axes when the silhouette touches a corner', () => {
    expect(
      outpaintEdgeConflict(
        { source: [480, 480], target, rect: [20, 10, 520, 520] },
        [60, 70, 480, 480],
      ),
    ).toEqual({
      sides: ['справа', 'снизу'],
      suggestion: [-40, -40, 520, 520],
    });
  });
  it('offers a crop at the same output resolution when both side edges are protected', () => {
    expect(outpaintEdgeConflict(frame, [0, 20, 480, 220])?.suggestion).toEqual([0, 0, 480, 480]);
    expect(
      outpaintEdgeConflict({ ...frame, target: [640, 640] }, [0, 20, 480, 220])?.suggestion,
    ).toBeUndefined();
  });
});

describe('outpaint crop after editing a mask', () => {
  const frame = {
    source: [1338, 2000] as PixelSize,
    target: [768, 768] as PixelSize,
    rect: [-91, 11, 1489, 1489] as PixelRect,
  };
  const mask: PixelRect = [211, 45, 1235, 1488];
  it('distinguishes the saved silhouette from the 27 pixel margin and fits the margin to the same frame', () => {
    const issue = cropProtectionIssue(frame.rect, mask, [184, 18, 1262, 1515]);
    expect(issue?.kind).toBe('margin');
    expect(issue?.text).toContain('снизу на 15 пикс.');
    expect(marginForOutpaint(frame, mask)).toBe(0.008);
    expect(cropProtectionIssue(frame.rect, mask, [200, 34, 1246, 1499])).toBeNull();
  });
  it('reports the actual clipped pixels on every side of the silhouette', () => {
    const mask: PixelRect = [211, 9, 1235, 1501];
    const issue = cropProtectionIssue(frame.rect, mask, [184, 0, 1262, 1528]);
    expect(issue?.kind).toBe('mask');
    expect(issue?.text).toContain('сверху на 2 пикс. и снизу на 1 пикс.');
    expect(marginForOutpaint(frame, mask)).toBeNull();
  });
  it('permits a zero margin when the silhouette ends exactly at the crop boundary', () => {
    const mask: PixelRect = [211, 45, 1235, 1500];
    expect(cropProtectionIssue(frame.rect, mask, [184, 18, 1262, 1527])?.kind).toBe('margin');
    expect(marginForOutpaint(frame, mask)).toBe(0);
    expect(cropProtectionIssue(frame.rect, mask, mask)).toBeNull();
  });
});

describe('outpaint margin for an unchanged frame', () => {
  const frame = {
    source: [64, 32] as PixelSize,
    rect: [-8, 0, 40, 40] as PixelRect,
    target: [32, 32] as PixelSize,
  };
  it('distinguishes padding from a silhouette at the extended edge', () => {
    expect(marginForOutpaint(frame, [1, 0, 25, 24])).toBe(0);
    expect(marginForOutpaint(frame, [3, 0, 25, 24])).toBe(0.062);
    expect(marginForOutpaint(frame, [0, 0, 25, 24])).toBeNull();
    expect(marginForOutpaint(frame, [3, 0, 25, 32])).toBeNull();
  });
  it('accounts for the opposite crop when reducing the margin', () => {
    expect(marginForOutpaint(frame, [12, 3, 31, 20])).toBe(0.031);
    expect(marginForOutpaint(frame, [12, 3, 33, 20])).toBeNull();
  });
});
