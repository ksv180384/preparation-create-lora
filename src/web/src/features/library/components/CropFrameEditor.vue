<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue';
import { RotateCcw, Scan } from 'lucide-vue-next';
import { useCropOutline } from './useCropOutline';
import CropPreviewPanel from './CropPreviewPanel.vue';
import CropSizeControls from './CropSizeControls.vue';
import ContextHint from '../../../shared/ui/ContextHint.vue';
import {
  frameViewBox,
  profileTarget,
  type Corner,
  containsProtection,
  positionInSource,
  type PixelRect,
  type PixelSize,
} from './cropFrame';

const props = defineProps<{
  src: string;
  source: PixelSize;
  target: PixelSize;
  suggested: PixelRect;
  protection?: PixelRect;
  disabled: boolean;
  extend?: boolean;
  multiple?: number;
}>();
const crop = defineModel<PixelRect>({ required: true });
const emit = defineEmits<{ editStart: []; editEnd: [] }>();
const { outline: visibleRect, resize, clear } = useCropOutline(() => crop.value);
const surface = ref<SVGSVGElement>();
const safe = computed(() => !props.protection || containsProtection(crop.value, props.protection));
const resizable = computed(() => props.extend || props.suggested[2] > props.target[0]);
const corners: Corner[] = ['nw', 'ne', 'se', 'sw'];
const handleScale = ref(1);
let observer: ResizeObserver | undefined;
function measure() {
  const m = surface.value?.getScreenCTM();
  if (m && m.a > 0) {
    handleScale.value = 1 / Math.hypot(m.a, m.b);
  }
}
onMounted(() => {
  observer = new ResizeObserver(measure);
  observer.observe(surface.value!);
  measure();
});
onBeforeUnmount(() => observer?.disconnect());
function cornerTransform(corner: Corner) {
  const [x, y, w, h] = visibleRect.value;
  return `translate(${corner.endsWith('w') ? x : x + w} ${corner.startsWith('n') ? y : y + h}) scale(${handleScale.value})`;
}
const movable = computed(
  () => props.extend || crop.value[2] < props.source[0] || crop.value[3] < props.source[1],
);
const changed = computed(() => crop.value.some((n, i) => n !== props.suggested[i]));
const frozenView = ref<PixelRect>();
const view = computed<PixelRect>(
  () =>
    frozenView.value ??
    (props.extend ? frameViewBox(props.source, crop.value, 0.12) : [0, 0, ...props.source]),
);
const outline = computed(() => {
  const [vx, vy, vw, vh] = view.value;
  const [x, y, w, h] = visibleRect.value;
  return `M${vx} ${vy}h${vw}v${vh}h-${vw}Z M${x} ${y}h${w}v${h}h-${w}Z`;
});
watch(view, measure, { flush: 'post' });
let drag: { id: number; pointer: DOMPoint; start: PixelRect; corner?: Corner } | undefined;
const dragging = ref(false);

function imagePoint(e: PointerEvent) {
  const matrix = surface.value?.getScreenCTM();
  return matrix ? new DOMPoint(e.clientX, e.clientY).matrixTransform(matrix.inverse()) : null;
}
function start(e: PointerEvent, corner?: Corner) {
  const point = imagePoint(e);
  if (
    props.disabled ||
    drag ||
    (corner ? !resizable.value : !movable.value) ||
    e.button !== 0 ||
    !point
  ) {
    return;
  }
  const handle = e.currentTarget as SVGElement;
  surface.value?.querySelector<SVGRectElement>('.handle')?.focus({ preventScroll: true });
  handle.setPointerCapture(e.pointerId);
  if (!corner) {
    clear();
  }
  emit('editStart');
  drag = { id: e.pointerId, pointer: point, start: [...crop.value], corner };
  frozenView.value = view.value;
  dragging.value = true;
}
function position(x: number, y: number, w = crop.value[2], h = crop.value[3]) {
  update(positionInSource(props.source, x, y, w, h, props.extend));
}
function update(rect: PixelRect) {
  if (rect.some((n, i) => n !== crop.value[i])) {
    crop.value = rect;
  }
}
function move(e: PointerEvent) {
  if (!drag || drag.id !== e.pointerId || props.disabled) {
    return;
  }
  const point = imagePoint(e);
  if (point) {
    const dx = point.x - drag.pointer.x,
      dy = point.y - drag.pointer.y;
    if (drag.corner) {
      update(
        resize(
          props.source,
          drag.start,
          profileTarget(props.target, props.multiple),
          drag.corner,
          dx,
          dy,
          !!props.extend,
          props.multiple ?? 1,
        ),
      );
    } else {
      position(drag.start[0] + dx, drag.start[1] + dy, drag.start[2], drag.start[3]);
    }
  }
}
function finish(e: PointerEvent) {
  if (drag?.id === e.pointerId) {
    drag = undefined;
    dragging.value = false;
    emit('editEnd');
  }
}
watch(crop, () => {
  if (!drag) {
    frozenView.value = undefined;
  }
});
onBeforeUnmount(() => {
  if (drag) {
    emit('editEnd');
  }
});
const arrows: Record<string, PixelSize> = {
  ArrowLeft: [-1, 0],
  ArrowRight: [1, 0],
  ArrowUp: [0, -1],
  ArrowDown: [0, 1],
};
function key(e: KeyboardEvent) {
  const delta = arrows[e.key];
  if (!delta) {
    return;
  }
  e.preventDefault();
  e.stopPropagation();
  if (!props.disabled) {
    const step = e.shiftKey ? 10 : 1;
    position(crop.value[0] + delta[0] * step, crop.value[1] + delta[1] * step);
  }
}
</script>
<template>
  <CropPreviewPanel
    class="crop-source"
    title="Рамка на исходнике"
    :size="source"
  >
    <template #action>
      <button
        v-if="extend"
        type="button"
        class="reset"
        title="Вписать рамку в окно"
        aria-label="Вписать рамку в окно"
        :disabled="!frozenView"
        @click="frozenView = undefined"
      >
        <Scan :size="16" />
      </button>
      <button
        title="Вернуть предложенную рамку"
        aria-label="Вернуть предложенную рамку"
        type="button"
        class="reset"
        :disabled="disabled || !changed"
        @click="crop = [...suggested]"
      >
        <RotateCcw :size="16" />
      </button>
    </template>
    <svg
      ref="surface"
      class="stage"
      :viewBox="view.join(' ')"
      aria-label="Граница обрезки на исходнике"
    >
      <rect
        v-if="extend"
        :x="view[0]"
        :y="view[1]"
        :width="view[2]"
        :height="view[3]"
        fill="#8a719f"
      />
      <image
        :href="src"
        :width="source[0]"
        :height="source[1]"
      />
      <path
        :d="outline"
        fill="#121019"
        fill-opacity=".66"
        fill-rule="evenodd"
      />
      <rect
        v-if="!safe && protection"
        :x="protection[0]"
        :y="protection[1]"
        :width="protection[2] - protection[0]"
        :height="protection[3] - protection[1]"
        fill="none"
        stroke="#fff"
        vector-effect="non-scaling-stroke"
        stroke-width="1.5"
        stroke-dasharray="5 4"
      />
      <rect
        class="handle"
        tabindex="0"
        role="group"
        aria-label="Рамка обрезки. Перемещайте мышью или стрелками."
        :aria-disabled="disabled || !movable"
        :class="{ dragging, unsafe: !safe, movable: movable && !disabled }"
        :x="visibleRect[0]"
        :y="visibleRect[1]"
        :width="visibleRect[2]"
        :height="visibleRect[3]"
        fill="transparent"
        stroke-width="2"
        vector-effect="non-scaling-stroke"
        @pointerdown.prevent="start($event)"
        @pointermove="move"
        @pointerup="finish"
        @pointercancel="finish"
        @lostpointercapture="finish"
        @keydown="key"
      />
      <g
        v-for="corner in resizable ? corners : []"
        :key="corner"
        class="corner"
        :data-corner="corner"
        :transform="cornerTransform(corner)"
        :aria-hidden="true"
        @pointerdown.prevent.stop="start($event, corner)"
        @pointermove="move"
        @pointerup="finish"
        @pointercancel="finish"
        @lostpointercapture="finish"
      >
        <rect
          x="-12"
          y="-12"
          width="24"
          height="24"
          fill="transparent"
        />
        <rect
          x="-4.5"
          y="-4.5"
          width="9"
          height="9"
          rx="1.5"
          fill="#fffdf7"
          stroke="#362d35"
          stroke-width="1.5"
        />
      </g>
    </svg>
    <template #controls>
      <CropSizeControls
        @edit-start="emit('editStart')"
        @edit-end="emit('editEnd')"
        :crop="crop"
        :source="source"
        :target="profileTarget(target, multiple)"
        :multiple="multiple"
        :suggested="suggested"
        :extend="extend"
        :disabled="disabled"
        @resize="update"
      />
      <p class="gesture">
        {{
          resizable
            ? 'Тяните за угол, чтобы изменить размер. Перетаскивайте за середину, чтобы переместить рамку.'
            : movable
              ? 'Для этого разрешения размер рамки фиксирован. Перетаскивайте рамку за середину.'
              : 'Рамка занимает весь исходник. Для обрезки выберите меньший размер результата.'
        }}
      </p>
      <ContextHint title="Как точно выставить рамку?"
        >Введите ширину или высоту в пикселях исходника. Вторая сторона подстроится под пропорции
        результата. При перетаскивании угла противоположный угол остаётся на месте. Стрелки сдвигают
        рамку на один пиксель, с Shift — на десять.</ContextHint
      >
    </template>
  </CropPreviewPanel>
</template>
<style scoped>
.reset {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border: 1px solid var(--line);
  border-radius: 6px;
  color: var(--muted);
}
.reset:hover:enabled {
  background: var(--pale);
}
.stage {
  display: block;
  width: 100%;
  height: 100%;
  overflow: visible;
  user-select: none;
  touch-action: pan-y;
}
.handle {
  stroke: #ffda70;
  touch-action: none;
}
.handle.unsafe {
  stroke: #ff795e;
}
.handle.movable {
  cursor: grab;
}
.handle.dragging {
  cursor: grabbing;
}
.handle:focus-visible {
  stroke-dasharray: 6 3;
}
.corner {
  touch-action: none;
  cursor: nwse-resize;
}
.corner[data-corner='ne'],
.corner[data-corner='sw'] {
  cursor: nesw-resize;
}
.corner:hover rect:last-child {
  fill: #ffda70;
}
.gesture {
  margin: 9px 0 0;
  font-size: 0.81rem;
  line-height: 1.45;
  color: var(--muted);
}
.crop-source :deep(.context-hint) {
  font-size: 0.79rem;
  margin: 4px 0 0;
}
.crop-source :deep(.context-hint summary) {
  min-height: 26px;
}
</style>
