<script setup lang="ts">
import { Scan } from 'lucide-vue-next';
import MaskOptionButton from './MaskOptionButton.vue';

defineProps<{ dark?: boolean; unavailable?: boolean; label?: string }>();
</script>
<template>
  <MaskOptionButton
    :icon="Scan"
    :label="label ?? 'Подогнать под маску'"
    hint="Подгоняет рамку обрезки под силуэт с защитным запасом и сохраняет пропорции кадра."
    :class="{ light: !dark }"
    :unavailable="unavailable"
  />
</template>
<style scoped>
.light {
  color: #60428a;
  background: #fcfaff;
  border-color: #d6cbdf;
}
.light:enabled:hover,
.light:focus-visible {
  background: #f1eafa;
  border-color: #957fae;
  outline-color: #7450b6;
}
.light[aria-disabled='true'] {
  background: #f5f3f6;
  border-color: var(--line);
  color: #8a8391;
}
</style>
