<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { TextCursorInput, Check } from 'lucide-vue-next';
import { ApiResponseError, apiData, createOnce } from '../../../shared/api/apiData';
import { apiFetch } from '../../../shared/api/apiFetch';
import { openSession } from '../../../shared/api/session';
import { useFrameVersion } from './frameVersions';
import { useFrameAutosave } from './useFrameAutosave';
import SourceCaptionGenerator from './SourceCaptionGenerator.vue';
import { useMaskCropTools } from './maskCropTools';

const props = defineProps<{ asset: string; collection: string }>();
const emit = defineEmits<{ loaded: [name: string] }>();
type Caption = {
  name: string;
  collection_id: string;
  caption_revision_id: string | null;
  text: string;
  version: number;
  source: string | null;
  locked: boolean;
};
const snapshot = useFrameVersion('caption');
const { captionFrame } = useMaskCropTools();
const key = 'caption-draft:' + props.asset;
const text = ref(''),
  base = ref(''),
  version = ref(0),
  captionRevision = ref<string | null>(null),
  source = ref<string | null>(null);
const loading = ref(true),
  applying = ref(false),
  conflict = ref(false),
  loadError = ref('');
const autosave = useFrameAutosave(() => snapshot.serialize(write));
const { pending, error } = autosave;
const sourceLabel = computed(
  () =>
    ({ manual: 'Вручную', imported: 'Из TXT', generated: 'LM Studio' })[source.value ?? ''] ?? '',
);
function persist() {
  sessionStorage.setItem(
    key,
    JSON.stringify({
      text: text.value,
      version: snapshot.expected(version.value),
      conflict: conflict.value,
    }),
  );
}
async function read() {
  await openSession();
  const data = await apiData<Caption>('images/' + props.asset + '/caption');
  if (data.collection_id !== props.collection) {
    throw new Error('Кадр отсутствует в коллекции.');
  }
  return data;
}
function useCurrent(data: Caption) {
  base.value = data.text;
  captionRevision.value = data.caption_revision_id;
  version.value = data.version;
  source.value = data.source;
}
async function initial() {
  loadError.value = '';
  loading.value = true;
  try {
    const data = await read();
    emit('loaded', data.name);
    useCurrent(data);
    const saved = JSON.parse(sessionStorage.getItem(key) ?? 'null');
    text.value = saved?.text ?? data.text;
    if (saved && text.value !== base.value) {
      conflict.value = saved.conflict || saved.version !== version.value;
      if (!conflict.value) {
        autosave.schedule();
      }
    }
  } catch (e) {
    loadError.value = e instanceof Error ? e.message : 'Подпись недоступна.';
  } finally {
    loading.value = false;
  }
}
onMounted(initial);
function changed() {
  persist();
  if (!conflict.value) {
    autosave.schedule();
  }
}
async function write() {
  if (conflict.value) {
    throw new Error('Сравните версии подписи.');
  }
  if (text.value === base.value) {
    sessionStorage.removeItem(key);
    return;
  }
  const sent = text.value,
    expected = snapshot.expected(version.value);
  const response = await apiFetch(`/api/images/${props.asset}/caption`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ text: sent, expected_version: expected, ...captionFrame.value }),
  });
  if (response.status === 409) {
    useCurrent(await read());
    conflict.value = true;
    persist();
    throw new Error('Версия кадра изменилась. Проверьте сохранённую подпись.');
  }
  if (!response.ok) {
    throw new Error('Не удалось сохранить подпись. Введённый текст сохранён в этом браузере.');
  }
  const { data } = await response.json();
  captionRevision.value = data.caption_revision_id;
  version.value = snapshot.committed(expected, data.version);
  source.value = data.source;
  base.value = sent;
  if (sent === text.value) {
    sessionStorage.removeItem(key);
  } else {
    persist();
  }
}
async function resolve(mine: boolean) {
  if (!mine) {
    try {
      useCurrent(await read());
    } catch {
      error.value = 'Не удалось перечитать подпись.';
      return;
    }
    text.value = base.value;
  }
  conflict.value = false;
  changed();
  await autosave.flush();
}
let accepting: Promise<void> | undefined;
async function applySuggestion(jobId: string) {
  applying.value = true;
  try {
    if (!(await autosave.flush()) || conflict.value) {
      throw new Error('Сначала завершите сохранение текущего текста.');
    }
    await snapshot.serialize(async () => {
      const expected = snapshot.expected(version.value);
      const data = await createOnce<
        Pick<Caption, 'caption_revision_id' | 'text' | 'version' | 'source'>
      >('images/' + props.asset + '/caption/apply', {
        expected_version: expected,
        expected_caption_revision_id: captionRevision.value,
        job_id: jobId,
      });
      captionRevision.value = data.caption_revision_id;
      version.value = snapshot.committed(data.version - 1, data.version);
      source.value = data.source;
      base.value = text.value = data.text;
      sessionStorage.removeItem(key);
    });
  } catch (e) {
    if (e instanceof ApiResponseError && e.status === 409) {
      const current = await read();
      useCurrent(current);
      text.value = current.text;
      throw new Error(
        'Сохранённая подпись изменилась. Сравните её с предложением модели перед применением.',
        { cause: e },
      );
    }
    throw e;
  } finally {
    applying.value = false;
    accepting = undefined;
  }
}
function accept(jobId: string) {
  accepting = applySuggestion(jobId);
  return accepting;
}
async function flush() {
  if (accepting) {
    try {
      await accepting;
    } catch {
      return false;
    }
  }
  return !conflict.value && (await autosave.flush());
}
defineExpose({ flush });
</script>
<template>
  <section class="caption-form">
    <div class="section-title">
      <TextCursorInput :size="17" />
      <h2>Подпись к изображению</h2>
      <small v-if="sourceLabel">{{ sourceLabel }}</small>
    </div>
    <textarea
      v-model="text"
      aria-label="Текст подписи"
      :disabled="loading || !!loadError || applying"
      rows="5"
      maxlength="65535"
      placeholder="Опишите, что видно в кадре…"
      @input="changed"
      @blur="autosave.flush"
    />
    <p
      v-if="loadError || error"
      role="alert"
      class="save-error"
    >
      {{ loadError || error }}
      <button
        v-if="loadError"
        class="text-btn"
        @click="initial"
      >
        Повторить загрузку
      </button>
      <button
        v-else-if="!conflict"
        class="text-btn"
        @click="flush"
      >
        Повторить сохранение
      </button>
    </p>
    <div
      v-if="conflict"
      class="comparison"
    >
      <strong>Сохранённая подпись</strong>
      <p>{{ base || 'Пустая подпись' }}</p>
      <button
        class="secondary"
        @click="resolve(false)"
      >
        Оставить сохранённую
      </button>
      <button
        class="secondary"
        @click="resolve(true)"
      >
        Сохранить мою версию
      </button>
    </div>
    <small
      v-else-if="!error && !loadError"
      class="save-state"
      role="status"
      ><Check
        v-if="!loading && !pending"
        :size="13"
      />{{ loading ? 'Загрузка…' : pending ? 'Сохранение…' : 'Автосохранение включено' }}</small
    >
  </section>
  <SourceCaptionGenerator
    :asset="asset"
    :collection="collection"
    :disabled="loading || !!loadError || conflict || applying"
    :apply="accept"
  />
</template>
<style scoped>
.caption-form {
  display: grid;
  gap: 8px;
  margin-bottom: 17px;
  padding-bottom: 15px;
  border-bottom: 1px solid var(--line);
  color: var(--ink);
}
.section-title,
.save-state {
  display: flex;
  align-items: center;
  gap: 7px;
}
.section-title {
  color: #624788;
}
.section-title h2 {
  margin: 0;
  color: var(--ink);
  font-size: 1rem;
}
.section-title small {
  margin-left: auto;
  color: var(--muted);
  font-size: 0.72rem;
}
.caption-form textarea {
  box-sizing: border-box;
  width: 100%;
  min-height: 84px;
  resize: vertical;
  border: 1px solid #cbc4d1;
  border-radius: 8px;
  background: #fff;
  padding: 9px 10px;
  color: var(--ink);
  font: inherit;
  font-size: 0.88rem;
  line-height: 1.55;
}
.caption-form textarea:focus {
  outline: 2px solid #8764ac;
  outline-offset: 1px;
}
.save-state {
  color: var(--muted);
  font-size: 0.75rem;
}
.save-error,
.comparison {
  color: #814624;
  font-size: 0.83rem;
  margin: 0;
}
.comparison {
  padding: 9px;
  background: #fff6e9;
  border-radius: 8px;
}
.comparison p {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
