import { describe, expect, it } from 'vitest';
import { brushReachesImage, type MaskPoint } from './maskStroke';
import type { PixelSize } from './cropFrame';

const image: PixelSize = [100, 60];
const touches = (start: MaskPoint, end = start) => brushReachesImage(start, end, image, 10);

describe('mask strokes at image edges', () => {
  it('uses the round tip at every edge and corner', () => {
    for (const point of [
      [-4, 30],
      [104, 30],
      [50, -4],
      [50, 64],
      [-3, -3],
    ] as MaskPoint[]) {
      expect(touches(point)).toBe(true);
    }
    expect(touches([-4, -4])).toBe(false);
    expect(touches([-5, 30])).toBe(false);
  });
  it('detects an entire crossing even when both sampled positions are outside', () => {
    expect(touches([-20, 30], [130, 30])).toBe(true);
    expect(touches([30, 80], [30, -15])).toBe(true);
    expect(touches([-20, -4], [120, -4])).toBe(true);
    expect(touches([-20, -6], [120, -6])).toBe(false);
  });
  it('distinguishes grazing a round corner from passing beyond it', () => {
    expect(touches([-8, 2], [2, -8])).toBe(true);
    expect(touches([-10, 2], [2, -10])).toBe(false);
  });
});
