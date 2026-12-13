<script setup lang="ts">
import { nextTick, onScopeDispose, ref, useTemplateRef, watch } from 'vue';
import { Download, LoaderCircle } from 'lucide-vue-next';
import { downloadUrl, exportStatus, type DatasetExport } from '../api/publication';

const props = defineProps<{ prepare: () => Promise<DatasetExport>; start?: boolean }>();
const emit = defineEmits<{ started: []; finished: [] }>();
const link = useTemplateRef('link');
const ready = ref('');
const busy = ref(false);
const error = ref('');
let timer: ReturnType<typeof setTimeout>;
let closed = false;
async function update(request: Promise<DatasetExport>) {
  try {
    const record = await request;
    if (closed) {
      return;
    }
    if (record.status === 'pending') {
      timer = setTimeout(() => void update(exportStatus(record.id)), 1200);
      return;
    }
    if (record.status !== 'ready') {
      throw new Error(record.error_message ?? 'Не удалось собрать ZIP. Повторите попытку.');
    }
    ready.value = downloadUrl(record.id);
    await nextTick();
    link.value?.click();
  } catch (e) {
    error.value =
      e instanceof Error && !(e instanceof TypeError)
        ? e.message
        : 'Не удалось связаться со студией. Повторите попытку.';
  }
  busy.value = false;
  if (!closed) {
    emit('finished');
  }
}
function download() {
  if (busy.value) {
    return;
  }
  if (ready.value) {
    link.value?.click();
    return;
  }
  busy.value = true;
  error.value = '';
  void update(props.prepare());
}
watch(
  () => props.start,
  (value) => {
    if (value) {
      emit('started');
      download();
    }
  },
  { immediate: true, flush: 'post' },
);
onScopeDispose(() => {
  closed = true;
  clearTimeout(timer);
});
</script>
<template>
  <div class="zip">
    <a
      v-if="ready"
      ref="link"
      class="primary"
      :href="ready"
      download
      ><Download :size="16" />Скачать ZIP</a
    >
    <button
      v-else
      type="button"
      class="primary"
      :disabled="busy"
      @click="download"
    >
      <component
        :is="busy ? LoaderCircle : Download"
        :class="{ spinner: busy }"
        :size="16"
        aria-hidden="true"
      />
      {{ busy ? 'Готовим ZIP…' : error ? 'Повторить скачивание' : 'Скачать ZIP' }}
    </button>
    <span
      v-if="busy"
      role="status"
      >Скачивание начнётся автоматически.</span
    >
    <span
      v-if="error"
      role="alert"
      >{{ error }}</span
    >
  </div>
</template>
<style scoped>
.zip {
  display: grid;
  justify-items: start;
  gap: 4px;
}
.zip span {
  color: var(--muted);
  font-size: 0.8rem;
  max-width: 28ch;
}
.zip .primary {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  white-space: nowrap;
}
@media (prefers-reduced-motion: no-preference) {
  .spinner {
    animation: turn 1.2s linear infinite;
  }
  @keyframes turn {
    to {
      transform: rotate(360deg);
    }
  }
}
</style>
