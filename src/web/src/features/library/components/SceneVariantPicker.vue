<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

defineProps<{ index: number; count: number; disabled: boolean }>();
const emit = defineEmits<{ step: [direction: number] }>();
</script>
<template>
  <div
    class="picker"
    role="group"
    aria-label="Варианты удаления персонажа"
  >
    <button
      type="button"
      aria-label="Предыдущий вариант"
      title="Предыдущий вариант (←)"
      :disabled="disabled"
      :aria-disabled="disabled || index <= 0"
      @click="index > 0 && emit('step', -1)"
    >
      <ChevronLeft
        :size="18"
        aria-hidden="true"
      />
    </button>
    <span
      aria-live="polite"
      aria-atomic="true"
      >Вариант {{ index + 1 }} из {{ count }}</span
    >
    <button
      type="button"
      aria-label="Следующий вариант"
      title="Следующий вариант (→)"
      :disabled="disabled"
      :aria-disabled="disabled || index >= count - 1"
      @click="index < count - 1 && emit('step', 1)"
    >
      <ChevronRight
        :size="18"
        aria-hidden="true"
      />
    </button>
  </div>
</template>
<style scoped>
.picker {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 2px;
  border: 1px solid var(--line);
  border-radius: 9px;
  background: #f7f5fa;
  font-size: 0.85rem;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.picker button {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 6px;
  color: #654288;
}
.picker button[aria-disabled='false']:hover,
.picker button:focus-visible {
  background: #eae2f4;
}
.picker button[aria-disabled='true'] {
  opacity: 0.35;
}
</style>
