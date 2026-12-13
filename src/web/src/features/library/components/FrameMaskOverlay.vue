<script setup lang="ts">
import { useId } from 'vue';
import type { PixelSize } from './cropFrame';

withDefaults(
  defineProps<{ asset: string; revision: string; source: PixelSize; color?: string }>(),
  { color: '#ffce47' },
);
const maskId = useId();
const emit = defineEmits<{ load: []; error: [] }>();
</script>
<template>
  <g aria-hidden="true">
    <defs>
      <mask
        :id="maskId"
        maskUnits="userSpaceOnUse"
        x="0"
        y="0"
        :width="source[0]"
        :height="source[1]"
      >
        <image
          :href="'/api/images/' + asset + '/protection/mask?current=' + revision"
          :width="source[0]"
          :height="source[1]"
          @load="emit('load')"
          @error="emit('error')"
        />
      </mask>
    </defs>
    <rect
      :width="source[0]"
      :height="source[1]"
      :fill="color"
      opacity=".55"
      :mask="'url(#' + maskId + ')'"
    />
  </g>
</template>
