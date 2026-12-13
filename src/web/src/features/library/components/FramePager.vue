<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

defineProps<{ index: number; total: number; canPrevious: boolean; canNext: boolean }>();
const emit = defineEmits<{ move: [direction: -1 | 1] }>();
</script>
<template>
  <div
    class="frame-pager"
    role="group"
    aria-label="Навигация по кадрам"
  >
    <button
      class="icon-btn"
      type="button"
      aria-label="Предыдущий кадр"
      title="Предыдущий кадр"
      :disabled="!canPrevious"
      @click="emit('move', -1)"
    >
      <ChevronLeft
        :size="17"
        aria-hidden="true"
      />
    </button>
    <span
      v-if="index >= 0"
      role="status"
      >Кадр {{ index + 1 }} из {{ total }}</span
    >
    <button
      class="icon-btn"
      type="button"
      aria-label="Следующий кадр"
      title="Следующий кадр"
      :disabled="!canNext"
      @click="emit('move', 1)"
    >
      <ChevronRight
        :size="17"
        aria-hidden="true"
      />
    </button>
  </div>
</template>
<style scoped>
.frame-pager {
  display: flex;
  flex: none;
  align-items: center;
  gap: 6px;
  color: var(--muted);
  font-size: 0.82rem;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.frame-pager button {
  flex: none;
  width: 32px;
  height: 32px;
}
.frame-pager button:disabled {
  opacity: 0.4;
}
</style>
