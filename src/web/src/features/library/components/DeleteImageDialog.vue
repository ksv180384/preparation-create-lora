<script setup lang="ts">
import { computed, nextTick, ref, useId, useTemplateRef } from 'vue';
import { Trash2 } from 'lucide-vue-next';
import { ApiResponseError } from '../../../shared/api/apiData';
import { deleteImage, getDeletionTargets, type DeletionTarget } from '../api/deleteImages';

const emit = defineEmits<{
  removed: [ids: string[], pending: number];
  unavailable: [ids: string[]];
  refresh: [];
}>();
const dialog = useTemplateRef('dialog');
const cancel = useTemplateRef('cancel');
const title = useId();
const targets = ref<DeletionTarget[]>([]);
const bulk = ref(false);
const loading = ref(false);
const skipped = ref(0);
const processed = ref(0);
const failures = ref<{ name: string; message: string }[]>([]);
const busy = ref(false);
const error = ref('');
const blocked = ref(false);
const showResult = computed(() => bulk.value && !busy.value && failures.value.length > 0);

let request = 0;
function show(frames: DeletionTarget[], selection: boolean) {
  request++;
  targets.value = frames;
  bulk.value = selection;
  loading.value = selection;
  skipped.value = 0;
  processed.value = 0;
  failures.value = [];
  error.value = '';
  blocked.value = false;
  dialog.value?.showModal();
  void nextTick(() => cancel.value?.focus());
}
function open(target: DeletionTarget) {
  show([{ id: target.id, original_name: target.original_name, version: target.version }], false);
}
async function openSelected(collection: string, selected: string[]) {
  const ids = [...new Set(selected)];
  show([], true);
  const current = request;
  try {
    const frames = await getDeletionTargets(collection, ids);
    if (request !== current || !dialog.value?.open) {
      return;
    }
    targets.value = frames;
    const available = new Set(frames.map((frame) => frame.id));
    const missing = ids.filter((id) => !available.has(id));
    skipped.value = missing.length;
    if (missing.length) {
      emit('unavailable', missing);
    }
  } catch (e) {
    if (request === current) {
      error.value = e instanceof Error ? e.message : 'Не удалось загрузить выбранные кадры.';
    }
  } finally {
    if (request === current) {
      loading.value = false;
    }
  }
}
async function remove() {
  if (!targets.value.length || loading.value || busy.value || blocked.value) {
    return;
  }
  busy.value = true;
  processed.value = 0;
  failures.value = [];
  const removed: string[] = [];
  let pending = 0;
  for (const target of targets.value) {
    try {
      const result = await deleteImage(target);
      removed.push(target.id);
      pending += Number(result.pending);
    } catch (e) {
      failures.value.push({
        name: target.original_name,
        message: e instanceof Error ? e.message : 'Не удалось удалить изображение.',
      });
      blocked.value =
        bulk.value || (e instanceof ApiResponseError && [404, 409, 422].includes(e.status));
    }
    processed.value++;
  }
  busy.value = false;
  if (removed.length) {
    emit('removed', removed, pending);
  } else if (blocked.value) {
    emit('refresh');
  }
  if (!failures.value.length) {
    dialog.value?.close();
  }
}
defineExpose({ open, openSelected });
</script>
<template>
  <dialog
    ref="dialog"
    class="delete-dialog"
    :aria-labelledby="title"
    @cancel="busy && $event.preventDefault()"
  >
    <header>
      <span class="delete-icon"
        ><Trash2
          :size="20"
          aria-hidden="true"
      /></span>
      <h2 :id="title">
        {{
          showResult
            ? 'Результат удаления'
            : bulk
              ? 'Удалить выбранные кадры?'
              : 'Удалить изображение?'
        }}
      </h2>
    </header>
    <p
      v-if="loading"
      role="status"
    >
      Загружаем выбранные кадры…
    </p>
    <p v-if="skipped">Пропущено недоступных кадров — {{ skipped }}.</p>
    <details v-if="bulk && targets.length && !showResult">
      <summary>Кадров к удалению — {{ targets.length }}</summary>
      <ul class="frame-list">
        <li
          v-for="target in targets"
          :key="target.id"
        >
          {{ target.original_name }}
        </li>
      </ul>
    </details>
    <p v-else-if="!bulk && targets.length">
      <strong>{{ targets[0].original_name }}</strong>
    </p>
    <p v-if="targets.length && !showResult">
      Исходники, маски, подписи и варианты обработки будут удалены безвозвратно. Кадры исчезнут из
      черновиков. Опустевшие неопубликованные черновики тоже будут удалены.
    </p>
    <p v-if="showResult">
      Убрано из галереи — {{ processed - failures.length }} из {{ targets.length }}.
    </p>
    <p
      v-if="bulk && busy"
      role="status"
    >
      Обработано {{ processed }} из {{ targets.length }}.
    </p>
    <div
      v-if="failures.length && !busy"
      role="alert"
      class="delete-error"
    >
      <strong v-if="bulk"
        >Не удалось удалить — {{ failures.length }} из {{ targets.length }}.</strong
      >
      <ul class="frame-list">
        <li
          v-for="(failure, index) in failures"
          :key="index"
        >
          {{ failure.name }} — {{ failure.message }}
        </li>
      </ul>
    </div>
    <p
      v-if="error"
      class="delete-error"
      role="alert"
    >
      {{ error }}
    </p>
    <footer>
      <button
        ref="cancel"
        type="button"
        class="secondary"
        :disabled="busy"
        @click="dialog?.close()"
      >
        {{ blocked || (!loading && !targets.length) ? 'Закрыть' : 'Отмена' }}
      </button>
      <button
        v-if="(!blocked || busy) && targets.length"
        type="button"
        class="delete-submit"
        :disabled="busy"
        @click="remove"
      >
        {{ busy ? 'Удаление…' : 'Удалить навсегда' }}
      </button>
    </footer>
  </dialog>
</template>
<style scoped>
.delete-dialog {
  width: min(390px, calc(100vw - 32px));
  padding: 22px;
  border: 1px solid var(--line);
  border-radius: 14px;
  color: var(--ink);
  box-shadow: 0 16px 60px #241c3740;
}
.delete-dialog::backdrop {
  background: #211b2ab0;
}
header,
footer,
.delete-icon {
  display: flex;
  align-items: center;
  gap: 10px;
}
.delete-icon {
  border-radius: 9px;
  background: #fbe9e9;
  padding: 8px;
  color: #a7313d;
}
h2 {
  margin: 0;
  font-size: 1.12rem;
}
p {
  margin: 12px 0;
  line-height: 1.45;
  overflow-wrap: anywhere;
}
.delete-error {
  background: #fcf0ef;
  color: #8a3033;
  padding: 10px;
  border-radius: 6px;
}
.frame-list {
  max-height: 10rem;
  overflow: auto;
  overflow-wrap: anywhere;
  padding-inline-start: 1.4rem;
}
footer {
  justify-content: flex-end;
  margin-top: 20px;
}
.delete-submit {
  background: #a52f40;
  color: white;
  border-radius: 7px;
  padding: 8px 14px;
  font-weight: 600;
}
.delete-submit:hover {
  background: #872435;
}
</style>
