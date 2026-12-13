<script setup lang="ts">
import { computed, ref } from 'vue';
import type { FrameCrop } from './cropFrame';
import CroppedFrameImage from './CroppedFrameImage.vue';
import { Minus, Plus, RotateCcw } from 'lucide-vue-next';
defineProps<{ asset: string; name: string; loading: boolean; crop?: FrameCrop }>();
const zoom = ref(1);
const pan = ref({ x: 0, y: 0 });
const failed = ref(false);
const transform = computed(
  () => 'translate(' + pan.value.x + 'px,' + pan.value.y + 'px) scale(' + zoom.value + ')',
);
let origin: { x: number; y: number } | null = null;
function drag(event: PointerEvent) {
  if (!event.isPrimary || event.button !== 0) {
    return;
  }
  (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
  origin = { x: event.clientX - pan.value.x, y: event.clientY - pan.value.y };
}
function move(event: PointerEvent) {
  if (origin && event.isPrimary) {
    pan.value = { x: event.clientX - origin.x, y: event.clientY - origin.y };
  }
}
function reset() {
  zoom.value = 1;
  pan.value = { x: 0, y: 0 };
}
</script>
<template>
  <div
    class="viewer"
    @pointerdown="drag"
    @pointermove="move"
    @pointerup="origin = null"
    @pointercancel="origin = null"
    @lostpointercapture="origin = null"
  >
    <CroppedFrameImage
      v-if="crop && asset && !failed"
      :asset="asset"
      :frame="crop"
      :name="name"
      :style="{ transform }"
      @error="failed = true"
    />
    <img
      v-else-if="asset && !failed"
      :src="'/api/media/' + asset"
      :alt="name"
      draggable="false"
      :style="{ transform }"
      @error="failed = true"
    />
    <div
      v-else-if="failed"
      class="viewer-state"
      role="alert"
    >
      Не удалось открыть изображение.
      <button
        class="secondary"
        @click="failed = false"
      >
        Повторить
      </button>
    </div>
    <p
      v-else
      role="status"
    >
      {{ loading ? 'Загрузка изображения…' : 'Изображение недоступно' }}
    </p>
  </div>
  <div class="preview-bar">
    <div
      role="group"
      aria-label="Масштаб изображения"
    >
      <button
        class="icon-btn"
        :disabled="zoom <= 0.5"
        aria-label="Уменьшить"
        @click="zoom -= 0.25"
      >
        <Minus :size="16" /></button
      ><output aria-label="Масштаб">{{ Math.round(zoom * 100) }}%</output
      ><button
        class="icon-btn"
        :disabled="zoom >= 4"
        aria-label="Увеличить"
        @click="zoom += 0.25"
      >
        <Plus :size="16" />
      </button>
    </div>
    <button
      class="text-btn"
      @click="reset"
    >
      <RotateCcw :size="15" />Сбросить
    </button>
  </div>
</template>
<style scoped>
.preview-bar,
.preview-bar > div {
  display: flex;
  align-items: center;
  gap: 8px;
}
.preview-bar {
  padding: 11px 15px;
  justify-content: space-between;
  flex-wrap: wrap;
}
.viewer {
  height: clamp(250px, 51vh, 580px);
  min-width: 0;
  overflow: hidden;
  touch-action: none;
  display: grid;
  grid-template: minmax(0, 1fr) / minmax(0, 1fr);
  place-items: center;
  cursor: grab;
  background: #272431;
  color: white;
}
.viewer:active {
  cursor: grabbing;
}
.viewer img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  user-select: none;
}
.viewer-state {
  text-align: center;
}
output {
  min-width: 45px;
  text-align: center;
  font-size: 0.85rem;
  font-variant-numeric: tabular-nums;
}
@media (max-width: 720px) {
  .viewer {
    height: clamp(210px, 35vh, 360px);
  }
}
</style>
