<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { LockKeyhole } from 'lucide-vue-next';
import PixelDimensionField from '../../../shared/ui/PixelDimensionField.vue';
import {
  aspectUnit,
  cropSizeUnit,
  enclosingFrame,
  positionInSource,
  type PixelRect,
  type PixelSize,
} from './cropFrame';
const props = defineProps<{
  crop: PixelRect;
  target: PixelSize;
  source: PixelSize;
  suggested: PixelRect;
  disabled: boolean;
  extend?: boolean;
  multiple?: number;
}>();
const emit = defineEmits<{ resize: [rect: PixelRect]; editStart: []; editEnd: [] }>();
const unit = computed(() => cropSizeUnit(props.target, props.multiple));
const min = computed(() => Math.ceil(props.target[0] / unit.value[0]));
const sliderMax = computed(() =>
  props.extend
    ? Math.max(
        min.value * 2,
        (enclosingFrame(props.source, props.target, props.multiple)[2] * 2) / unit.value[0],
        Math.ceil(props.crop[2] / unit.value[0]),
      )
    : Math.floor(props.suggested[2] / unit.value[0]),
);
const max = computed(() =>
  props.extend ? Math.floor(100000000 / Math.max(...unit.value)) : sliderMax.value,
);
const fixed = computed(() => min.value >= max.value);
const edit = ref<{ axis: 0 | 1; value: number | ''; start: PixelRect } | null>(null);
const snappedSteps = ref<number | null>(null);
const hint = computed(() => {
  const entry = edit.value;
  if (entry) {
    const u = unit.value[entry.axis];
    if (entry.value === '' || entry.value < min.value * u || entry.value > max.value * u) {
      return `Введите от ${min.value * u} до ${max.value * u} пикселей.`;
    }
    const n = Math.round(entry.value / u);
    if (n * u !== entry.value) {
      return roundedSize(n);
    }
  }
  return snappedSteps.value === null ? '' : roundedSize(snappedSteps.value);
});
function roundedSize(n: number) {
  return `Ближайший допустимый размер — ${n * unit.value[0]} × ${n * unit.value[1]} пикс.`;
}
watch(
  () => props.crop[2],
  (width) => {
    if (snappedSteps.value !== null && width !== snappedSteps.value * unit.value[0]) {
      snappedSteps.value = null;
    }
  },
);

const axes = [0, 1] as const;
function sizeAt(axis: 0 | 1) {
  return props.crop[axis === 0 ? 2 : 3];
}
function begin(axis: 0 | 1) {
  emit('editStart');
  snappedSteps.value = null;
  edit.value = { axis, value: sizeAt(axis), start: [...props.crop] };
}
function resize(steps: number, start: PixelRect) {
  const w = unit.value[0] * steps,
    h = unit.value[1] * steps;
  const [x, y, oldW, oldH] = start;
  emit(
    'resize',
    positionInSource(props.source, x + (oldW - w) / 2, y + (oldH - h) / 2, w, h, props.extend),
  );
}
function input(axis: 0 | 1, value: number | '') {
  if (!edit.value || edit.value.axis !== axis) {
    begin(axis);
  }
  const entry = edit.value!;
  entry.value = value;
  if (
    value !== '' &&
    value >= min.value * unit.value[axis] &&
    value <= max.value * unit.value[axis]
  ) {
    resize(Math.round(value / unit.value[axis]), entry.start);
  }
}
function commit() {
  const entry = edit.value;
  if (!entry) {
    return;
  }
  snappedSteps.value = null;
  if (entry.value !== '') {
    const n = Math.max(
      min.value,
      Math.min(max.value, Math.round(entry.value / unit.value[entry.axis])),
    );
    resize(n, entry.start);
    if (n * unit.value[entry.axis] !== entry.value) {
      snappedSteps.value = n;
    }
  }
  edit.value = null;
  emit('editEnd');
}
function slide(e: Event) {
  snappedSteps.value = null;
  resize((e.currentTarget as HTMLInputElement).valueAsNumber, props.crop);
}
</script>
<template>
  <fieldset
    class="crop-size"
    :disabled="disabled || fixed"
  >
    <legend>Размер рамки</legend>
    <div class="numbers">
      <PixelDimensionField
        v-for="axis in axes"
        :key="axis"
        :label="axis === 0 ? 'Ширина' : 'Высота'"
        :name="axis === 0 ? 'Ширина рамки' : 'Высота рамки'"
        :min="min * unit[axis]"
        :max="max * unit[axis]"
        :step="unit[axis]"
        :model-value="edit?.axis === axis ? edit.value : sizeAt(axis)"
        @focus="begin(axis)"
        @update:model-value="input(axis, $event)"
        @commit="commit"
      />
      <span
        class="ratio"
        title="Пропорции рамки закреплены"
        ><LockKeyhole
          :size="14"
          aria-hidden="true"
        />{{ aspectUnit(target).join(' : ') }}</span
      >
    </div>
    <input
      v-if="!fixed"
      class="scale"
      type="range"
      aria-label="Размер рамки"
      :min="min"
      :max="sliderMax"
      step="1"
      :value="crop[2] / unit[0]"
      :aria-valuetext="crop.slice(2).join(' × ') + ' пикселей'"
      @input="slide"
      @pointerdown="emit('editStart')"
      @pointerup="emit('editEnd')"
      @pointercancel="emit('editEnd')"
      @lostpointercapture="emit('editEnd')"
    />
  </fieldset>
  <p
    v-if="hint"
    role="status"
    class="size-note"
  >
    {{ hint }}
  </p>
</template>
<style scoped>
.crop-size {
  border: 0;
  margin: 0;
  padding: 0;
  min-width: 0;
}
.crop-size legend {
  font-size: 0.86rem;
  font-weight: 670;
  margin-bottom: 7px;
}
.numbers {
  display: grid;
  grid-template-columns: repeat(2, minmax(65px, 128px)) auto;
  gap: 9px;
  align-items: end;
}
.ratio {
  display: flex;
  align-items: center;
  gap: 5px;
  align-self: end;
  height: 34px;
  color: #625076;
  font-size: 0.77rem;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.scale {
  display: block;
  width: 100%;
  height: 16px;
  margin: 9px 0 0;
  accent-color: var(--violet);
}
.size-note {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 0.79rem;
}
</style>
