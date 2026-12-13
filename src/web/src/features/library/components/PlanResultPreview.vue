<script setup lang="ts">
import { useId } from 'vue';
import FrameMaskOverlay from './FrameMaskOverlay.vue';
import CropPreviewPanel from './CropPreviewPanel.vue';
import type { GeometryOption, PixelRect } from './cropFrame';
defineProps<{
  plan: Pick<GeometryOption, 'source' | 'canvas' | 'offset' | 'retained'> & {
    protection_revision_id?: string;
  };
  crop: PixelRect;
  asset: string;
  normalized: string | null;
  mask: boolean;
}>();
const hatch = useId();
</script>
<template>
  <CropPreviewPanel
    class="result"
    title="Итоговый кадр"
    :size="plan.canvas"
  >
    <svg
      class="preview"
      :viewBox="'0 0 ' + plan.canvas.join(' ')"
      width="100%"
      height="260"
      aria-label="Предпросмотр итогового кадра"
    >
      <defs>
        <pattern
          :id="hatch"
          width="12"
          height="12"
          patternUnits="userSpaceOnUse"
        >
          <rect
            width="12"
            height="12"
            fill="#d9c9e8"
          />
          <path
            d="M-3 3L3 -3 M0 12L12 0 M9 15L15 9"
            stroke="#ad8fc5"
            stroke-width="2"
          />
        </pattern>
      </defs>
      <rect
        :width="plan.canvas[0]"
        :height="plan.canvas[1]"
        :fill="'url(#' + hatch + ')'"
      />
      <rect
        :x="plan.offset[0]"
        :y="plan.offset[1]"
        :width="plan.retained[0]"
        :height="plan.retained[1]"
        fill="#efedf0"
      />
      <svg
        :x="plan.offset[0]"
        :y="plan.offset[1]"
        :width="plan.retained[0]"
        :height="plan.retained[1]"
        :viewBox="crop.join(' ')"
        preserveAspectRatio="none"
      >
        <image
          :href="'/api/media/' + normalized"
          :width="plan.source[0]"
          :height="plan.source[1]"
        />
        <FrameMaskOverlay
          v-if="mask && plan.protection_revision_id"
          :asset="asset"
          :revision="plan.protection_revision_id"
          :source="plan.source"
        />
      </svg>
    </svg>
    <template #controls><slot /></template>
  </CropPreviewPanel>
</template>
<style scoped>
.preview {
  display: block;
  width: 100%;
  height: 100%;
}
</style>
