<script setup lang="ts">
import { Undo2, Redo2 } from 'lucide-vue-next';
import { useMaskCropTools } from './maskCropTools';
defineProps<{ disabled?: boolean }>();
const { history, pendingCropEdit, endCropEdit } = useMaskCropTools();
function undo() {
  endCropEdit();
  history.undo();
}
</script>
<template>
  <div
    class="history-controls"
    role="group"
    aria-label="История действий"
  >
    <button
      type="button"
      aria-label="Назад"
      title="Отменить последнее действие (Ctrl+Z)"
      :disabled="disabled || (!pendingCropEdit && !history.canUndo.value)"
      @click="undo"
    >
      <Undo2 :size="18" />
    </button>
    <button
      type="button"
      aria-label="Вперёд"
      title="Повторить действие (Ctrl+Shift+Z)"
      :disabled="disabled || pendingCropEdit || !history.canRedo.value"
      @click="history.redo"
    >
      <Redo2 :size="18" />
    </button>
  </div>
</template>
<style scoped>
.history-controls {
  display: inline-flex;
  flex-direction: inherit;
  gap: 4px;
}
.history-controls button {
  width: 34px;
  height: 34px;
  display: grid;
  place-items: center;
  border: 1px solid currentColor;
  border-radius: 6px;
  color: inherit;
}
.history-controls button:enabled:hover {
  background: color-mix(in srgb, currentColor 12%, transparent);
}
.history-controls button:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: 1px;
}
.history-controls button:disabled {
  opacity: 0.4;
}
</style>
