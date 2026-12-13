<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, shallowRef, useTemplateRef, watch } from 'vue';
import { Eye, EyeOff, Frame, RotateCcw, SquareDashed } from 'lucide-vue-next';
import MaskOptionButton from './MaskOptionButton.vue';
import PreparedFramePicker from './PreparedFramePicker.vue';
import { frameViewBox, needsOutpaint } from './cropFrame';
import { useMaskCropTools } from './maskCropTools';
import MaskToolPalette, { type MaskTool } from './MaskToolPalette.vue';

const props = defineProps<{
  asset: string;
  src: string;
  fallbackSrc?: string;
  width: number;
  height: number;
  ready: boolean;
  busy: boolean;
  drawing: boolean;
  message: string;
}>();
const { crop, showGuide, toggleGuide, restoredCrop } = useMaskCropTools();
const tool = defineModel<MaskTool>('tool', { required: true });
const diameter = defineModel<number>('diameter', { required: true });
const visible = defineModel<boolean>('visible', { required: true });
const emit = defineEmits<{ strokeStart: [event: PointerEvent] }>();
type Point = { x: number; y: number };
const viewport = useTemplateRef('viewport');
const bounds = shallowRef({ width: 0, height: 0 });
const viewKey = 'mask-view:' + props.asset;
const storedView = sessionStorage.getItem(viewKey);
const values = (storedView ?? '1,0.5,0.5').split(',').map(Number);
const center = shallowRef<Point>({ x: values[1], y: values[2] });
const zoom = ref(values[0]);
onUnmounted(() =>
  sessionStorage.setItem(viewKey, [zoom.value, center.value.x, center.value.y].join(',')),
);
const hover = shallowRef<Point | null>(null);
const pan = shallowRef<{ id: number; start: Point; center: Point } | null>(null);
const minZoom = 0.25,
  maxZoom = 16;
// Leave room to work just beyond all four edges when the image is fitted.
function fittedScale(imageWidth: number, imageHeight: number) {
  const { width, height } = bounds.value;
  const inset = Math.min(24, Math.min(width, height) * 0.06);
  return imageWidth && imageHeight
    ? Math.min((width - 2 * inset) / imageWidth, (height - 2 * inset) / imageHeight)
    : 0;
}
const fitScale = computed(() => fittedScale(props.width, props.height));
const scale = computed(() => fitScale.value * zoom.value);
const frame = computed(() => {
  const width = props.width * scale.value,
    height = props.height * scale.value;
  return {
    width,
    height,
    left: bounds.value.width / 2 - center.value.x * width,
    top: bounds.value.height / 2 - center.value.y * height,
  };
});
const frameStyle = computed(() => ({
  width: frame.value.width + 'px',
  height: frame.value.height + 'px',
  left: frame.value.left + 'px',
  top: frame.value.top + 'px',
}));
const paintable = computed(
  () => props.ready && !props.busy && visible.value && tool.value !== 'hand' && !pan.value,
);
const ringStyle = computed(() => {
  const position = hover.value;
  if (!position || !paintable.value || !scale.value) {
    return null;
  }
  const size = diameter.value * scale.value + 'px';
  return { left: position.x + 'px', top: position.y + 'px', width: size, height: size };
});
let resize: ResizeObserver | undefined;
onMounted(() => {
  const node = viewport.value!;
  resize = new ResizeObserver(([entry]) => {
    bounds.value = { width: entry.contentRect.width, height: entry.contentRect.height };
  });
  resize.observe(node);
});
onUnmounted(() => resize?.disconnect());

function local(event: MouseEvent): Point {
  const rect = viewport.value!.getBoundingClientRect();
  return { x: event.clientX - rect.left, y: event.clientY - rect.top };
}
const visibleArea = computed(() => {
  const f = crop.value;
  return showGuide.value && f && needsOutpaint(f.source, f.rect)
    ? frameViewBox(f.source, f.rect, 0.06)
    : null;
});
function setCenter(x: number, y: number) {
  const [left, top, width, height] = visibleArea.value ?? [0, 0, props.width, props.height];
  center.value = {
    x: Math.min((left + width) / props.width, Math.max(left / props.width, x)),
    y: Math.min((top + height) / props.height, Math.max(top / props.height, y)),
  };
}
function setZoom(value: number, anchor: Point) {
  const next = Math.max(minZoom, Math.min(maxZoom, value));
  const { width, height } = frame.value;
  if (!width || !height || next === zoom.value) {
    return;
  }
  // Keep the source pixel beneath the pointer fixed on the screen.
  const shift = 1 - zoom.value / next;
  setCenter(
    center.value.x + ((anchor.x - bounds.value.width / 2) * shift) / width,
    center.value.y + ((anchor.y - bounds.value.height / 2) * shift) / height,
  );
  zoom.value = next;
}
function wheel(event: WheelEvent) {
  if (!props.ready) {
    return;
  }
  event.preventDefault();
  if (pan.value || props.drawing) {
    return;
  }
  const unit =
    event.deltaMode === WheelEvent.DOM_DELTA_LINE
      ? 16
      : event.deltaMode === WheelEvent.DOM_DELTA_PAGE
        ? bounds.value.height
        : 1;
  const anchor = local(event);
  hover.value = anchor;
  setZoom(zoom.value * 2 ** ((-event.deltaY * unit) / 480), anchor);
}
function changeZoom(event: Event) {
  setZoom(Number((event.target as HTMLInputElement).value), {
    x: bounds.value.width / 2,
    y: bounds.value.height / 2,
  });
}
function fit() {
  if (visibleArea.value && scale.value > 0) {
    const [x, y, w, h] = visibleArea.value;
    zoom.value = fittedScale(w, h) / fitScale.value;
    center.value = { x: (x + w / 2) / props.width, y: (y + h / 2) / props.height };
  } else {
    zoom.value = 1;
    center.value = { x: 0.5, y: 0.5 };
  }
}
let initialView = !storedView;
watch(
  restoredCrop,
  () => {
    initialView = true;
  },
  { flush: 'sync' },
);
watch(
  [() => props.ready, crop, bounds, restoredCrop],
  () => {
    if (initialView && props.ready && crop.value && scale.value > 0) {
      fit();
      initialView = false;
    }
  },
  { flush: 'post' },
);
function startPan(event: PointerEvent) {
  if (event.isPrimary && event.button === 0 && paintable.value) {
    hover.value = local(event);
  }
  if (
    !props.ready ||
    props.drawing ||
    pan.value ||
    !(event.button === 1 || (event.button === 0 && tool.value === 'hand'))
  ) {
    return;
  }
  event.preventDefault();
  event.stopPropagation();
  pan.value = { id: event.pointerId, start: local(event), center: center.value };
  viewport.value!.setPointerCapture(event.pointerId);
  hover.value = null;
}
function move(event: PointerEvent) {
  const position = local(event);
  if (pan.value?.id === event.pointerId) {
    const drag = pan.value;
    event.stopPropagation();
    if (frame.value.width && frame.value.height) {
      setCenter(
        drag.center.x - (position.x - drag.start.x) / frame.value.width,
        drag.center.y - (position.y - drag.start.y) / frame.value.height,
      );
    }
    return;
  }
  if (event.isPrimary) {
    hover.value = event.pointerType === 'touch' && !event.buttons ? null : position;
  }
}
function finish(event: PointerEvent) {
  if (pan.value?.id === event.pointerId) {
    pan.value = null;
    if (event.type === 'pointerup' && event.pointerType !== 'touch') {
      hover.value = local(event);
    }
    if (viewport.value?.hasPointerCapture(event.pointerId)) {
      viewport.value.releasePointerCapture(event.pointerId);
    }
  }
  if (event.type === 'pointercancel' || event.pointerType === 'touch') {
    hover.value = null;
  }
}
function choose(next: MaskTool) {
  tool.value = next;
  if (next !== 'hand') {
    visible.value = true;
  }
}
</script>
<template>
  <div class="options">
    <label class="tool-size"
      ><span>Диаметр кисти</span
      ><input
        v-model.number="diameter"
        aria-label="Диаметр кисти"
        type="range"
        min="1"
        max="200"
        :disabled="!ready || busy || drawing"
      /><output>{{ diameter }} пикс.</output></label
    >
    <slot name="person-count" />
    <label class="tool-zoom"
      ><span>Масштаб</span
      ><input
        aria-label="Масштаб"
        type="range"
        :value="zoom"
        :min="minZoom"
        :max="maxZoom"
        step=".05"
        :disabled="!ready || drawing"
        @input="changeZoom"
      /><output>{{ Math.round(zoom * 100) }}%</output></label
    >
    <MaskOptionButton
      class="zoom-reset"
      :icon="RotateCcw"
      label="Вписать изображение"
      hint="Показать весь исходник вместе с видимой рамкой обрезки"
      :disabled="!ready || drawing"
      @click="fit"
    />
    <div
      class="overlay-tools"
      role="group"
      aria-label="Маска и обрезка"
    >
      <span class="removal-tool"><slot name="scene-removal" /></span>
      <MaskOptionButton
        label="Показать маску"
        :hint="visible ? 'Скрыть слой маски' : 'Показать слой маски'"
        :icon="visible ? Eye : EyeOff"
        :pressed="visible"
        :disabled="!ready || busy || drawing"
        @click="visible = !visible"
      />
      <div
        class="frame-tools"
        role="group"
        aria-label="Рамка кадра"
      >
        <MaskOptionButton
          label="Рамка обрезки"
          :hint="showGuide ? 'Скрыть границы кадра' : 'Показать границы кадра'"
          :icon="showGuide ? Frame : SquareDashed"
          :pressed="showGuide"
          :disabled="!ready || drawing"
          @click="toggleGuide"
        />
        <PreparedFramePicker
          :asset="asset"
          compact
          :disabled="!ready || busy || drawing"
        />
      </div>
      <div
        class="mask-actions"
        role="group"
        aria-label="Действия с кадром"
      >
        <slot name="options" />
      </div>
    </div>
  </div>
  <div class="work-area">
    <MaskToolPalette
      :tool="tool"
      :disabled="!ready || busy || drawing"
      @choose="choose"
    />
    <div
      ref="viewport"
      class="mask-viewport"
      :class="{ grabbing: pan, hand: tool === 'hand', painting: paintable }"
      @wheel="wheel"
      @pointerdown.capture="startPan"
      @pointerdown.self="emit('strokeStart', $event)"
      @pointermove.capture="move"
      @pointerleave="hover = null"
      @pointerup="finish"
      @pointercancel="finish"
      @lostpointercapture="finish"
      @mousedown.middle.prevent
      @auxclick.middle.prevent
    >
      <div
        v-if="ready"
        class="mask-image"
        :style="frameStyle"
      >
        <img
          :src="src"
          alt="Нормализованный исходник"
          draggable="false"
        /><slot />
      </div>
      <img
        v-else-if="fallbackSrc"
        :src="fallbackSrc"
        class="source-fallback"
        alt="Исходное изображение"
      />
      <p
        v-if="!ready"
        class="mask-placeholder"
        :class="{ 'over-source': fallbackSrc }"
      >
        {{ busy ? 'Загрузка маски…' : message }}
      </p>
      <span
        v-if="ringStyle"
        class="brush-ring"
        :style="ringStyle"
        aria-hidden="true"
      ></span>
    </div>
  </div>
  <div class="work-foot">
    <span><i></i>Тяните за край рамки для перемещения, за угол — для изменения размера</span
    ><small v-if="ready">{{ width }} × {{ height }} пикс.</small>
  </div>
</template>
<style scoped>
.work-foot,
.work-foot span,
.options,
.options label {
  display: flex;
  align-items: center;
  gap: 8px;
}
.work-foot {
  justify-content: space-between;
  flex-wrap: wrap;
  padding: 11px 15px;
}
.work-foot {
  color: var(--muted);
  font-size: 0.82rem;
}
.work-foot i {
  width: 11px;
  height: 11px;
  border-radius: 4px;
  background: #b46dff;
}
.options {
  flex-wrap: wrap;
  gap: 7px 14px;
  padding: 7px 11px;
  background: #393540;
  color: #eee9f2;
  border-bottom: 1px solid #514a58;
  font-size: 0.77rem;
}
.options label {
  min-height: 28px;
  gap: 6px;
}
.options input {
  width: clamp(45px, 5vw, 82px);
  min-width: 0;
  accent-color: #c3a0eb;
}
.options output {
  font-variant-numeric: tabular-nums;
  min-width: 4em;
  text-align: right;
}
.overlay-tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px;
  margin-left: auto;
}
.removal-tool {
  display: inline-flex;
  padding-inline-end: 8px;
  margin-inline-end: 3px;
  border-inline-end: 1px solid #736a7d;
}
.frame-tools {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}
.mask-actions {
  display: flex;
  align-items: center;
  gap: 5px;
  margin-inline-start: 3px;
  padding-inline-start: 8px;
  border-inline-start: 1px solid #736a7d;
}
.work-area {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  background: #26232c;
}
.mask-viewport {
  position: relative;
  min-width: 0;
  height: clamp(250px, 51vh, 580px);
  overflow: hidden;
  touch-action: none;
  user-select: none;
  background: #24222b;
}
.mask-image {
  position: absolute;
}
.mask-image img,
.mask-image :deep(canvas) {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}
.mask-image :deep(canvas) {
  opacity: 0.64;
}
.mask-viewport.painting {
  cursor: none;
}
.hand {
  cursor: grab;
}
.grabbing {
  cursor: grabbing;
}
.brush-ring {
  position: absolute;
  transform: translate(-50%, -50%);
  border-radius: 50%;
  box-shadow:
    0 0 0 1px #17151b,
    inset 0 0 0 1px white;
  pointer-events: none;
}
.source-fallback {
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.mask-placeholder.over-source {
  position: absolute;
  inset: auto 0 0;
  background: #24222bd9;
}
.mask-placeholder {
  padding: 16px;
  color: #eee;
}
@media (max-width: 720px) {
  .mask-viewport {
    height: clamp(230px, 38vh, 360px);
  }
}
@media (max-width: 460px) {
  .options {
    gap: 4px 10px;
  }
  .options label {
    display: grid;
    grid-template-columns: auto minmax(26px, 1fr) auto;
  }
  .tool-size {
    flex: 1;
  }
  .options input {
    width: 100%;
  }
  .tool-zoom {
    flex: 1 1 50%;
  }
  .zoom-reset {
    margin-left: auto;
  }
  .overlay-tools {
    flex-basis: 100%;
    margin: 3px 0 0;
    padding: 5px 0 0;
    justify-content: flex-end;
    border-top: 1px solid #625a69;
  }
}
</style>
