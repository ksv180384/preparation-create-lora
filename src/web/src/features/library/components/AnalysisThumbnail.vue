<script setup lang="ts">
import { Image as ImageIcon } from 'lucide-vue-next';
defineProps<{ thumbnail: string | null; name?: string; contain?: boolean }>();
</script>
<template>
  <span
    class="analysis-thumb"
    :class="{ contain }"
  >
    <img
      v-if="thumbnail"
      :src="'/api/media/' + thumbnail"
      :alt="name ?? ''"
      loading="lazy"
      decoding="async"
    />
    <ImageIcon
      v-else
      :size="20"
      aria-hidden="true"
    />
  </span>
</template>
<style scoped>
.analysis-thumb {
  display: grid;
  place-items: center;
  overflow: hidden;
  min-width: 0;
  min-height: 0;
  border-radius: 7px;
  background: #f0ecf4;
  color: #897a96;
}
img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.contain img {
  object-fit: contain;
}
</style>
