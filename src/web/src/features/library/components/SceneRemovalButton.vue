<script setup lang="ts">
import { computed, reactive, ref, onBeforeUnmount, useTemplateRef, watch } from 'vue';
import { Check, Eye, UserRoundMinus, X } from 'lucide-vue-next';
import MaskOptionButton from './MaskOptionButton.vue';
import RedrawBackgroundButton from './RedrawBackgroundButton.vue';
import SceneVariantPicker from './SceneVariantPicker.vue';
import DeleteSceneVariantButton from './DeleteSceneVariantButton.vue';
import { apiData } from '../../../shared/api/apiData';
import { sceneCopy } from '../api/sceneCopy';
import {
  listSceneVariants,
  removeScenePerson,
  sceneVariantPng,
  type SceneSelection,
  type SceneVariant,
} from '../api/sceneRemoval';

const props = defineProps<{
  asset: string;
  selection: () => Promise<SceneSelection>;
  src: string;
  collection: string;
  name: string;
  unavailable: boolean;
}>();
const dialog = useTemplateRef('dialog');
const preview = ref('');
const showOriginal = ref(false);
const error = ref('');
const saving = ref(false);
const variants = ref<SceneVariant[]>([]);
const selectedId = ref('');
const index = computed(() => variants.value.findIndex((v) => v.id === selectedId.value));
const selected = computed(() => variants.value[index.value]);
const copies = reactive(new Map<string, string>());
const saved = computed(() => copies.get(selectedId.value) || selected.value?.saved_asset_id);
const previewError = ref('');
const oversized = ref(false);
const status = ref('');
const runningId = ref<string | null>(null);
const cancelling = ref(false);
const generating = ref(false);
let maskSnapshot: SceneSelection | undefined;
let keepSelection = false;
let request: AbortController | undefined;
let persist: ReturnType<typeof sceneCopy> | undefined;
function filename() {
  const suffix =
    variants.value.length > 1
      ? ` — без персонажа — вариант ${index.value + 1}.png`
      : ' — без персонажа.png';
  const stem = Array.from((props.name || 'Кадр').replace(/\.[^.]+$/, ''));
  const encoder = new TextEncoder();
  while (encoder.encode(stem.join('') + suffix).length > 255) {
    stem.pop();
  }
  return stem.join('') + suffix;
}

watch(
  () => selected.value?.artifact_id,
  async (_, __, onCleanup) => {
    const variant = selected.value;
    preview.value = '';
    previewError.value = '';
    persist = undefined;
    oversized.value = false;
    showOriginal.value = false;
    if (!variant) {
      return;
    }
    const controller = new AbortController();
    let url: string | undefined;
    onCleanup(() => {
      controller.abort();
      if (url) {
        URL.revokeObjectURL(url);
      }
    });
    try {
      const png = await sceneVariantPng(variant, controller.signal);
      controller.signal.throwIfAborted();
      const file = new File([png], filename(), { type: 'image/png' });
      url = URL.createObjectURL(file);
      preview.value = url;
      oversized.value = file.size > 50 * 1024 * 1024;
      persist = sceneCopy(props.collection, file);
    } catch (e) {
      if (!controller.signal.aborted) {
        previewError.value = e instanceof Error ? e.message : 'Не удалось открыть вариант.';
      }
    }
  },
  { flush: 'sync' },
);

function step(direction: number) {
  const next = variants.value[index.value + direction];
  if (next && !saving.value) {
    keepSelection = true;
    selectedId.value = next.id;
  }
}

function removed(id: string) {
  const position = variants.value.findIndex((variant) => variant.id === id);
  if (position < 0) {
    return;
  }
  variants.value = variants.value.filter((variant) => variant.id !== id);
  selectedId.value = (variants.value[position] ?? variants.value.at(-1))?.id ?? '';
  copies.delete(id);
  error.value = '';
}

function reset() {
  request?.abort();
  request = undefined;
  maskSnapshot = undefined;
  selectedId.value = '';
  variants.value = [];
  copies.clear();
  generating.value = false;
  runningId.value = null;
  cancelling.value = false;
  error.value = '';
}
onBeforeUnmount(reset);

async function open() {
  if (props.unavailable || !dialog.value || dialog.value.open) {
    return;
  }
  reset();
  dialog.value.showModal();
  await generate();
}

async function generate(redraw = false) {
  if (generating.value || saving.value) {
    return;
  }
  generating.value = true;
  keepSelection = false;
  error.value = '';
  const controller = new AbortController();
  request = controller;
  status.value = redraw ? 'Запускаем новый вариант…' : 'Подготавливаем маску…';
  try {
    if (!maskSnapshot) {
      const snapshot = await props.selection();
      controller.signal.throwIfAborted();
      const history = await listSceneVariants(props.asset, snapshot);
      controller.signal.throwIfAborted();
      maskSnapshot = snapshot;
      variants.value = history;
      selectedId.value = history.at(-1)?.id ?? '';
    }
    // The queue uses the latest ready run as its deduplication token, even when viewing an older PNG.
    const latest = variants.value.at(-1);
    const resultId = await removeScenePerson(
      props.asset,
      maskSnapshot,
      controller.signal,
      (label, id) => {
        status.value = label;
        runningId.value = id;
      },
      redraw ? latest?.id : undefined,
      !redraw,
    );
    controller.signal.throwIfAborted();
    if (!resultId) {
      variants.value = [];
      selectedId.value = '';
      return;
    }
    if (!variants.value.some((v) => v.id === resultId)) {
      const history = await listSceneVariants(props.asset, maskSnapshot);
      controller.signal.throwIfAborted();
      variants.value = history;
      if (!history.some((v) => v.id === resultId)) {
        selectedId.value = selected.value?.id ?? history.at(-1)?.id ?? '';
        throw new Error('Этот вариант больше недоступен.');
      }
    }
    if (!keepSelection || !selected.value) {
      selectedId.value = resultId;
    }
  } catch (e) {
    if (!controller.signal.aborted) {
      error.value = e instanceof Error ? e.message : 'Не удалось получить результат ComfyUI.';
    }
  } finally {
    if (request === controller) {
      generating.value = false;
      runningId.value = null;
    }
  }
}
async function cancel() {
  const controller = request;
  if (!runningId.value || cancelling.value) {
    return;
  }
  cancelling.value = true;
  try {
    await apiData('generation-runs/' + runningId.value + '/cancel', 'POST');
  } catch (e) {
    if (request === controller) {
      error.value = e instanceof Error ? e.message : 'Не удалось отменить запуск.';
    }
  } finally {
    if (request === controller) {
      cancelling.value = false;
    }
  }
}
async function save() {
  const variant = selected.value;
  if (!variant || !persist || saving.value || saved.value) {
    return;
  }
  saving.value = true;
  keepSelection = true;
  error.value = '';
  try {
    copies.set(variant.id, await persist());
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось сохранить копию.';
  } finally {
    saving.value = false;
  }
}
</script>
<template>
  <MaskOptionButton
    label="Удалить персонажа"
    hint="Выделите фигуру кистью или автомаской. ComfyUI дорисует фон внутри выделения по окружающей сцене."
    :icon="UserRoundMinus"
    :unavailable="unavailable"
    aria-haspopup="dialog"
    @click="open"
  />
  <dialog
    ref="dialog"
    class="scene-dialog"
    aria-label="Удаление персонажа"
    @close="reset"
    @keydown.stop
    @keydown.left.prevent="step(-1)"
    @keydown.right.prevent="step(1)"
    @cancel.stop="saving && $event.preventDefault()"
  >
    <header>
      <span class="scene-icon"
        ><UserRoundMinus
          :size="21"
          aria-hidden="true"
      /></span>
      <div>
        <h2>Удаление персонажа</h2>
        <small>{{ name }}</small>
      </div>
      <button
        type="button"
        class="dismiss"
        aria-label="Закрыть удаление персонажа"
        :disabled="saving"
        @click="dialog?.close()"
        autofocus
      >
        <X :size="19" />
      </button>
    </header>
    <div
      v-if="selected"
      class="preview"
    >
      <img
        v-if="preview"
        :src="showOriginal ? src : preview"
        :alt="showOriginal ? 'Исходная сцена' : 'Сцена без выделенного персонажа'"
      />
      <p
        v-else
        class="preview-status"
        :role="previewError ? 'alert' : 'status'"
      >
        {{ previewError || 'Загружаем вариант…' }}
      </p>
    </div>
    <div
      v-if="selected"
      class="preview-tools"
    >
      <SceneVariantPicker
        :index="index"
        :count="variants.length"
        :disabled="saving"
        @step="step"
      />
      <div class="variant-actions">
        <button
          type="button"
          class="compare"
          :disabled="!preview"
          :aria-pressed="showOriginal"
          @click="showOriginal = !showOriginal"
        >
          <Eye :size="16" />{{ showOriginal ? 'Показать результат' : 'Показать исходник' }}
        </button>
        <DeleteSceneVariantButton
          :asset="asset"
          :variant="selected.id"
          :position="index + 1"
          :saved="!!saved"
          :disabled="saving || generating"
          @removed="removed"
        />
      </div>
    </div>
    <p
      v-if="!selected && !generating && !error && maskSnapshot"
      class="empty"
      role="status"
    >
      Для этой маски пока нет вариантов.
    </p>
    <p
      v-if="generating && !error"
      class="progress"
      role="status"
    >
      <progress aria-label="Восстановление фона" />ComfyUI · {{ status }}
    </p>
    <p
      v-if="error"
      class="error"
      role="alert"
    >
      {{ error }}
    </p>
    <footer>
      <span
        v-if="saved"
        class="success"
        role="status"
        ><Check :size="16" />Копия сохранена в коллекции</span
      >
      <small v-else-if="oversized">PNG больше 50 МиБ. Его можно сохранить на компьютер.</small>
      <button
        v-else
        type="button"
        class="secondary"
        :disabled="saving"
        @click="dialog?.close()"
      >
        {{ generating ? 'Закрыть окно' : 'Вернуться к маске' }}
      </button>
      <button
        v-if="runningId"
        type="button"
        class="secondary"
        :disabled="cancelling"
        @click="cancel"
      >
        {{ cancelling ? 'Отменяем…' : 'Отменить запуск' }}
      </button>
      <template v-if="selected">
        <RedrawBackgroundButton
          label="Перерисовать"
          hint="ComfyUI создаст другой вариант фона внутри этой же маски."
          :busy="saving || generating"
          @click="generate(true)"
        />
        <RouterLink
          v-if="saved"
          class="primary"
          :to="{ name: 'viewer', params: { collection, asset: saved }, hash: '#mask' }"
          >Открыть копию</RouterLink
        >
        <a
          v-else-if="oversized"
          class="primary"
          :href="preview"
          :download="filename()"
          >Скачать PNG</a
        >
        <button
          v-else
          type="button"
          class="primary"
          :disabled="saving || !preview"
          @click="save"
        >
          {{ saving ? 'Сохраняем…' : 'Сохранить копию в коллекции' }}
        </button>
      </template>
      <button
        v-else-if="!generating && maskSnapshot"
        class="primary"
        type="button"
        @click="generate(true)"
      >
        Создать вариант
      </button>
    </footer>
  </dialog>
</template>
<style scoped>
.scene-dialog {
  box-sizing: border-box;
  width: min(760px, calc(100% - 24px));
  max-height: calc(100dvh - 24px);
  margin: auto;
  padding: 0;
  overflow: auto;
  overscroll-behavior: contain;
  border: 1px solid var(--line);
  border-radius: 15px;
  background: white;
  color: var(--ink);
  box-shadow: 0 18px 70px #17121e55;
}
.scene-dialog::backdrop {
  background: #211c2ac4;
}
header,
footer,
.compare,
.success {
  display: flex;
  align-items: center;
  gap: 9px;
}
header,
footer {
  padding: 13px 16px;
}
header > div {
  min-width: 0;
}
h2 {
  margin: 0;
  font-size: 1.05rem;
}
small {
  color: var(--muted);
  overflow-wrap: anywhere;
}
.scene-icon,
.dismiss {
  display: grid;
  place-items: center;
  flex: none;
  width: 36px;
  height: 36px;
  border-radius: 9px;
}
.scene-icon {
  background: #f0e7f8;
  color: #674185;
}
.dismiss {
  margin-inline-start: auto;
  color: var(--muted);
}
.dismiss:hover {
  background: #f2eef6;
}
.preview {
  position: relative;
  background: #25222b;
  text-align: center;
}
.preview img,
.preview-status {
  display: block;
  width: 100%;
  height: min(56dvh, 500px);
  object-fit: contain;
}
.preview-status {
  display: grid;
  place-items: center;
  margin: 0;
  color: #eee8f5;
}
.preview-tools {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex-wrap: wrap;
  padding: 8px 16px;
}
.compare {
  background: white;
  color: var(--ink);
  border: 1px solid var(--line);
  padding: 7px 10px;
  border-radius: 7px;
}
.variant-actions {
  display: flex;
  align-items: center;
  gap: 6px;
}
.empty {
  padding: 24px 16px;
  text-align: center;
  color: var(--muted);
}
footer {
  justify-content: space-between;
  flex-wrap: wrap;
  border-top: 1px solid var(--line);
}
.progress,
.error {
  margin: 0;
  padding: 18px;
  font-size: 0.92rem;
}
.progress {
  display: grid;
  gap: 10px;
}
.progress progress {
  accent-color: var(--accent);
}
.error {
  color: #893246;
  background: #fff3f5;
}
.success {
  color: #296849;
}
</style>
