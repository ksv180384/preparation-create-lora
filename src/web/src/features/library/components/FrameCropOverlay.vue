<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import { useCropOutline } from './useCropOutline';
import {
  frameViewBox,
  positionInSource,
  profileTarget,
  type Corner,
  type PixelRect,
  type PixelSize,
} from './cropFrame';
const props = defineProps<{
  source: PixelSize;
  rect: PixelRect;
  movable?: boolean;
  thumbnail?: string;
  suggested?: boolean;
  target?: PixelSize;
  multiple?: number;
}>();
const emit = defineEmits<{ move: [rect: PixelRect]; editStart: []; editEnd: [] }>();
const svg = ref<SVGSVGElement>();
const { outline, resize, clear } = useCropOutline(() => props.rect);
const corners: Corner[] = ['nw', 'ne', 'se', 'sw'];
let drag: { pointer: number; point: DOMPoint; rect: PixelRect; corner?: Corner } | undefined;
function point(e: PointerEvent) {
  const matrix = svg.value?.getScreenCTM();
  return matrix && new DOMPoint(e.clientX, e.clientY).matrixTransform(matrix.inverse());
}
function start(e: PointerEvent, corner?: Corner) {
  const origin = point(e);
  if (!origin || e.button !== 0 || drag) {
    return;
  }
  (e.currentTarget as SVGElement).setPointerCapture(e.pointerId);
  drag = { pointer: e.pointerId, point: origin, rect: [...props.rect], corner };
  if (!corner) {
    clear();
  }
  svg.value?.querySelector<SVGElement>('.crop-edge')?.focus({ preventScroll: true });
  emit('editStart');
}
function shift(rect: PixelRect, dx: number, dy: number) {
  const moved = positionInSource(props.source, rect[0] + dx, rect[1] + dy, rect[2], rect[3], true);
  if (moved.some((n, i) => n !== props.rect[i])) {
    emit('move', moved);
  }
}
function move(e: PointerEvent) {
  const position = point(e);
  if (drag?.pointer === e.pointerId && position) {
    const dx = position.x - drag.point.x,
      dy = position.y - drag.point.y;
    if (drag.corner && props.target) {
      const next = resize(
        props.source,
        drag.rect,
        profileTarget(props.target, props.multiple),
        drag.corner,
        dx,
        dy,
        true,
        props.multiple ?? 1,
      );
      if (next.some((n, i) => n !== props.rect[i])) {
        emit('move', next);
      }
    } else {
      shift(drag.rect, dx, dy);
    }
  }
}
function finish(e: PointerEvent) {
  if (drag?.pointer === e.pointerId) {
    drag = undefined;
    emit('editEnd');
  }
}
onBeforeUnmount(() => {
  if (drag) {
    emit('editEnd');
  }
});
function keyboard(e: KeyboardEvent) {
  const delta: Record<string, PixelSize> = {
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
    ArrowUp: [0, -1],
    ArrowDown: [0, 1],
  };
  const offset = delta[e.key];
  if (!offset) {
    return;
  }
  e.preventDefault();
  e.stopPropagation();
  const step = e.shiftKey ? 10 : 1;
  shift(props.rect, offset[0] * step, offset[1] * step);
}
</script>
<template>
  <svg
    ref="svg"
    class="crop-guide"
    :viewBox="thumbnail ? frameViewBox(source, rect, 0.015).join(' ') : '0 0 ' + source.join(' ')"
    :class="{ editable: movable }"
    :aria-hidden="!movable || undefined"
    :aria-label="movable ? 'Рамка обрезки поверх маски' : undefined"
  >
    <image
      v-if="thumbnail"
      :href="thumbnail"
      :width="source[0]"
      :height="source[1]"
    />
    <slot />
    <g
      :transform="'translate(' + outline[0] + ' ' + outline[1] + ')'"
      fill="none"
    >
      <rect
        :width="outline[2]"
        :height="outline[3]"
        stroke="#302231"
        stroke-width="4"
        :stroke-dasharray="suggested ? '5 4' : undefined"
        vector-effect="non-scaling-stroke"
      />
      <rect
        :width="outline[2]"
        :height="outline[3]"
        stroke="#ffda70"
        stroke-width="2"
        :stroke-dasharray="suggested ? '5 4' : undefined"
        vector-effect="non-scaling-stroke"
      />
      <rect
        v-if="movable"
        class="crop-edge"
        :width="outline[2]"
        :height="outline[3]"
        stroke="transparent"
        stroke-width="13"
        vector-effect="non-scaling-stroke"
        tabindex="0"
        role="group"
        aria-label="Переместить рамку обрезки"
        @pointerdown.prevent="start($event)"
        @pointermove="move"
        @pointerup="finish"
        @lostpointercapture="finish"
        @pointercancel="finish"
        @keydown="keyboard"
      >
        <title>Перетащите рамку за край или сдвиньте стрелками</title>
      </rect>
      <g v-if="movable && target">
        <g
          v-for="corner in corners"
          :key="corner"
          class="corner"
          :data-corner="corner"
          :transform="
            'translate(' +
            (corner.endsWith('w') ? 0 : outline[2]) +
            ' ' +
            (corner.startsWith('n') ? 0 : outline[3]) +
            ')'
          "
          @pointerdown.prevent="start($event, corner)"
          @pointermove="move"
          @pointerup="finish"
          @pointercancel="finish"
          @lostpointercapture="finish"
        >
          <path
            d="M0 0h.001"
            stroke="transparent"
            stroke-width="20"
            stroke-linecap="round"
            vector-effect="non-scaling-stroke"
          />
          <path
            d="M0 0h.001"
            stroke="#382c30"
            stroke-width="9"
            stroke-linecap="square"
            vector-effect="non-scaling-stroke"
          />
          <path
            d="M0 0h.001"
            stroke="#ffda70"
            stroke-width="6"
            stroke-linecap="square"
            vector-effect="non-scaling-stroke"
          />
        </g>
      </g>
    </g>
  </svg>
</template>
<style scoped>
.crop-guide {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  pointer-events: none;
}
.crop-guide.editable {
  overflow: visible;
}
.crop-edge {
  pointer-events: stroke;
  cursor: move;
  touch-action: none;
}
.corner {
  pointer-events: stroke;
  cursor: nwse-resize;
  touch-action: none;
}
.corner[data-corner='ne'],
.corner[data-corner='sw'] {
  cursor: nesw-resize;
}
.crop-edge:focus-visible {
  stroke: #fff9;
  stroke-width: 5;
  outline: none;
}
</style>
