import { computed, onScopeDispose, shallowRef, watch } from 'vue';
import { resizeFromCorner, type Corner, type PixelRect, type PixelSize } from './cropFrame';

export function useCropOutline(current: () => PixelRect) {
  const preview = shallowRef<PixelRect>();
  const outline = computed(() => preview.value ?? current());
  let animation = 0;
  let target: PixelRect | undefined;
  let lastFrame = 0;
  let targetChanged = 0;

  function clear() {
    cancelAnimationFrame(animation);
    animation = 0;
    target = undefined;
    preview.value = undefined;
  }
  function paint(time: number) {
    const goal = target;
    if (!goal) {
      return;
    }
    if (time - targetChanged >= 80) {
      clear();
      return;
    }
    const amount = 1 - Math.exp(-Math.max(0, time - lastFrame) / 14);
    preview.value = outline.value.map((n, i) => n + (goal[i]! - n) * amount) as PixelRect;
    lastFrame = time;
    animation = requestAnimationFrame(paint);
  }
  function resize(
    source: PixelSize,
    start: PixelRect,
    size: PixelSize,
    corner: Corner,
    dx: number,
    dy: number,
    extend: boolean,
    multiple: number,
  ) {
    const next = resizeFromCorner(source, start, size, corner, dx, dy, extend, multiple);
    const previous = target ?? current();
    if (
      next.some((n, i) => n !== previous[i]) &&
      !window.matchMedia('(prefers-reduced-motion: reduce)').matches
    ) {
      target = next;
      targetChanged = performance.now();
      if (!animation) {
        preview.value = outline.value;
        lastFrame = targetChanged;
        animation = requestAnimationFrame(paint);
      }
    }
    return next;
  }
  watch(current, (rect) => {
    const goal = target;
    if (goal && rect.some((n, i) => n !== goal[i])) {
      clear();
    }
  });
  onScopeDispose(clear);
  return { outline, resize, clear };
}
