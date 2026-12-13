<script setup lang="ts">
import type { FrameCrop } from './cropFrame';

defineProps<{ asset: string; frame: FrameCrop; name: string }>();
const emit = defineEmits<{ error: [] }>();
</script>
<template>
  <svg
    width="100%"
    height="100%"
    :viewBox="'0 0 ' + frame.target.join(' ')"
    role="img"
    :aria-label="name"
  >
    <svg
      :width="frame.target[0]"
      :height="frame.target[1]"
      :viewBox="frame.rect.join(' ')"
      overflow="hidden"
    >
      <image
        :href="'/api/media/' + asset"
        :width="frame.source[0]"
        :height="frame.source[1]"
        preserveAspectRatio="none"
        @error="emit('error')"
      />
    </svg>
  </svg>
</template>
