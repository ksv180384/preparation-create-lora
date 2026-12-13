import { effectScope, ref } from 'vue';
import { expect, it, vi } from 'vitest';
import { useCropOutline } from './useCropOutline';
import type { PixelRect } from './cropFrame';

it('tracks successive snapped targets during continuous movement without waiting for pointerup', () => {
  const scope = effectScope();
  let paint: FrameRequestCallback;
  let time = 0;
  vi.spyOn(performance, 'now').mockImplementation(() => time);
  vi.stubGlobal('window', { matchMedia: () => ({ matches: false }) });
  vi.stubGlobal('requestAnimationFrame', (cb: FrameRequestCallback) => {
    paint = cb;
    return 1;
  });
  vi.stubGlobal('cancelAnimationFrame', () => {});
  try {
    const start: PixelRect = [20, 20, 512, 512];
    const actual = ref<PixelRect>(start);
    const editor = scope.run(() => useCropOutline(() => actual.value))!;
    const move = (offset: number) => {
      actual.value = editor.resize([2048, 2048], start, [256, 256], 'se', offset, offset, true, 32);
    };
    const tick = () => {
      time += 16;
      paint(time);
    };
    move(40);
    tick();
    expect(editor.outline.value[2]).toBeGreaterThan(512);
    expect(editor.outline.value[2]).toBeLessThan(544);
    for (let i = 0; i < 10; i++) {
      move(i % 2 ? 42 : 38);
      tick();
    }
    expect(editor.outline.value).toEqual([20, 20, 544, 544]);
    let previous = 544;
    for (const delta of [64, 96, 128, 160]) {
      move(delta);
      tick();
      expect(editor.outline.value[2]).toBeGreaterThan(previous);
      expect(editor.outline.value[2]).toBeLessThan(actual.value[2]);
      previous = editor.outline.value[2];
    }
    for (let i = 0; i < 5; i++) {
      tick();
    }
    expect(editor.outline.value).toEqual(actual.value);
  } finally {
    scope.stop();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  }
});
