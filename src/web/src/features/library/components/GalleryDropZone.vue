<script setup lang="ts">
import { ref } from 'vue';
import { Upload } from 'lucide-vue-next';
const props = defineProps<{ enabled: boolean }>();
const emit = defineEmits<{ files: [files: FileList] }>();
const depth = ref(0);
function filesOver(event: DragEvent) {
  if (!event.dataTransfer?.types.includes('Files')) {
    return false;
  }
  event.preventDefault();
  event.dataTransfer.dropEffect = props.enabled ? 'copy' : 'none';
  return props.enabled;
}
function enter(event: DragEvent) {
  if (filesOver(event)) {
    depth.value++;
  }
}
function leave() {
  depth.value = Math.max(0, depth.value - 1);
}
function drop(event: DragEvent) {
  depth.value = 0;
  if (filesOver(event) && event.dataTransfer?.files.length) {
    emit('files', event.dataTransfer.files);
  }
}
</script>
<template>
  <div
    class="gallery-drop"
    @dragenter="enter"
    @dragover="filesOver"
    @dragleave="leave"
    @drop="drop"
  >
    <slot />
    <div
      v-if="enabled && depth"
      class="drop-prompt"
    >
      <span><Upload :size="22" />Добавить в эту коллекцию</span>
    </div>
  </div>
</template>
<style scoped>
.gallery-drop {
  position: relative;
}
.drop-prompt {
  position: absolute;
  inset: 0;
  z-index: 2;
  display: grid;
  place-items: center;
  border: 2px dashed #7855ab;
  border-radius: 12px;
  background: rgba(245, 239, 254, 0.78);
  pointer-events: none;
  color: #54347f;
}
.drop-prompt span {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 10px 15px;
  border-radius: 8px;
  background: white;
  font-weight: 650;
}
</style>
