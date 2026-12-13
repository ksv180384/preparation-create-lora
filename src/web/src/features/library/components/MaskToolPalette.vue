<script setup lang="ts">
import { Brush, Eraser, Hand } from 'lucide-vue-next';
import FrameHistoryControls from './FrameHistoryControls.vue';
export type MaskTool = 'brush' | 'eraser' | 'hand';
defineProps<{ tool: MaskTool; disabled: boolean }>();
const emit = defineEmits<{ choose: [tool: MaskTool] }>();
const tools = [
  { id: 'brush', label: 'Кисть', icon: Brush },
  { id: 'eraser', label: 'Ластик', icon: Eraser },
  { id: 'hand', label: 'Перемещение', icon: Hand },
] as const;
</script>
<template>
  <div
    class="palette"
    role="group"
    aria-label="Инструменты маски"
  >
    <button
      v-for="item in tools"
      :key="item.id"
      type="button"
      :aria-label="item.label"
      :title="item.label"
      :aria-pressed="tool === item.id"
      :disabled="disabled"
      @click="emit('choose', item.id)"
    >
      <component
        :is="item.icon"
        :size="19"
        aria-hidden="true"
      />
    </button>
    <div
      class="divider"
      aria-hidden="true"
    ></div>
    <FrameHistoryControls :disabled="disabled" />
  </div>
</template>
<style scoped>
.palette {
  color: #e4deed;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 8px 5px;
  background: #302d37;
  border-right: 1px solid #49444f;
}
.palette button {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 6px;
  color: #e4deed;
  border: 1px solid transparent;
}
.palette button[aria-pressed='true'] {
  background: #574666;
  color: #f8eeff;
  border-color: #93819f;
}
.palette button:hover:enabled {
  background: #494250;
}
.palette button:focus-visible {
  outline: 2px solid #d5afff;
  outline-offset: 1px;
}
.palette button:disabled {
  color: #ada6b7;
  opacity: 0.5;
}
.divider {
  width: 23px;
  height: 1px;
  background: #56505e;
  margin: 3px 0;
}
@media (pointer: coarse) {
  .palette button {
    width: 38px;
    height: 39px;
  }
}
</style>
