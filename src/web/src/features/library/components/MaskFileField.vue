<script setup lang="ts">
import { notify } from '../../../shared/ui/toasts';
import { onBeforeUnmount, ref, watch } from 'vue';
import { ImageUp, X } from 'lucide-vue-next';
const props = defineProps<{ disabled: boolean }>();
const file = defineModel<File | null>({ required: true });
const preview = ref('');
const dragDepth = ref(0);
let selection = 0;
watch(
  file,
  (value, _, onCleanup) => {
    const url = value ? URL.createObjectURL(value) : '';
    preview.value = url;
    onCleanup(() => {
      if (url) {
        URL.revokeObjectURL(url);
      }
    });
  },
  { immediate: true },
);
onBeforeUnmount(() => {
  selection++;
});
async function choose(files: FileList | null) {
  if (props.disabled || !files?.length) {
    return;
  }
  const current = ++selection;
  const candidate = files[0];
  file.value = null;
  if (files.length !== 1) {
    notify('Выберите одну PNG-маску.', 'error');
    return;
  }
  try {
    const bytes = new Uint8Array(await candidate.slice(0, 8).arrayBuffer());
    if (current !== selection || props.disabled) {
      return;
    }
    const signature = [137, 80, 78, 71, 13, 10, 26, 10];
    if (!signature.every((byte, i) => bytes[i] === byte)) {
      notify('Для маски нужен файл PNG.', 'error');
      return;
    }
    file.value = candidate;
  } catch {
    if (current === selection) {
      notify('Не удалось прочитать файл. Выберите его ещё раз.', 'error');
    }
  }
}
function browse(event: Event) {
  const input = event.target as HTMLInputElement;
  void choose(input.files);
  input.value = '';
}
function drop(event: DragEvent) {
  dragDepth.value = 0;
  void choose(event.dataTransfer?.files ?? null);
}
function remove() {
  selection++;
  file.value = null;
}
function failed() {
  remove();
  notify('Не удалось открыть выбранное PNG-изображение.', 'error');
}
</script>
<template>
  <div class="file-field">
    <label
      class="file-drop"
      :class="{ over: dragDepth > 0 && !disabled, unavailable: disabled }"
      @dragenter.prevent="dragDepth++"
      @dragleave.prevent="dragDepth = Math.max(0, dragDepth - 1)"
      @dragover.prevent
      @drop.prevent="drop"
    >
      <input
        type="file"
        accept=".png,image/png"
        aria-label="Чёрно-белый PNG"
        :disabled="disabled"
        @change="browse"
      />
      <span class="upload-mark"
        ><ImageUp
          :size="23"
          aria-hidden="true"
      /></span>
      <span class="upload-copy"
        ><strong>{{ file ? 'Заменить PNG' : 'Выбрать PNG' }}</strong
        ><span>или перетащите файл сюда</span></span
      >
    </label>
    <div
      v-if="file && preview"
      class="selected-file"
    >
      <img
        :src="preview"
        alt="Предпросмотр выбранного PNG"
        @error="failed"
      />
      <span>{{ file.name }}</span
      ><button
        type="button"
        class="icon-btn"
        title="Убрать файл"
        aria-label="Убрать файл"
        :disabled="disabled"
        @click="remove"
      >
        <X :size="16" />
      </button>
    </div>
  </div>
</template>
<style scoped>
.file-field {
  min-width: 0;
  margin: 12px 0;
}
.file-field .file-drop {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 12px;
  padding: 17px 12px;
  border: 1.5px dashed #b5a2c9;
  border-radius: 12px;
  background: #f8f5fb;
  color: #563779;
  cursor: pointer;
  text-align: left;
}
.file-drop:not(.unavailable):hover,
.file-drop.over {
  border-color: #7950a6;
  background: #efe5fa;
}
.file-drop:focus-within {
  outline: 3px solid #aa8ccc;
  outline-offset: 3px;
}
.file-drop.unavailable {
  opacity: 0.55;
  cursor: not-allowed;
}
.file-drop input {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  clip-path: inset(50%);
  overflow: hidden;
}
.upload-mark {
  display: grid;
  place-items: center;
  flex: none;
  width: 40px;
  height: 40px;
  border-radius: 11px;
  background: #ece2f6;
}
.upload-copy {
  display: grid;
  gap: 2px;
}
.upload-copy strong {
  font-size: 0.92rem;
}
.upload-copy > span {
  color: var(--muted);
  font-size: 0.8rem;
}
.selected-file {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  margin-top: 8px;
  padding: 8px;
  border: 1px solid var(--line);
  border-radius: 9px;
  font-size: 0.83rem;
}
.selected-file img {
  grid-column: 1 / -1;
  width: 100%;
  height: 130px;
  object-fit: contain;
  background: #e8e4ed;
  border-radius: 6px;
}
.selected-file span {
  overflow-wrap: anywhere;
}
</style>
