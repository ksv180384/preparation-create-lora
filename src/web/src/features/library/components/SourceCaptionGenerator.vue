<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { useId, computed, onMounted, onBeforeUnmount, ref } from 'vue';
import { Scan, Sparkles } from 'lucide-vue-next';
import { ApiResponseError, apiData, createOnce } from '../../../shared/api/apiData';
import { useMaskCropTools } from './maskCropTools';
import { framePlacement, needsOutpaint } from './cropFrame';

const clipId = useId();
const props = defineProps<{
  asset: string;
  collection: string;
  disabled: boolean;
  apply: (jobId: string) => Promise<void>;
}>();
const {
  crop,
  cropVersion,
  persistence,
  unsavedResolution,
  saveForProcessing,
  normalized,
  captionFrame,
  captionFrameLoading,
} = useMaskCropTools();
const hasCrop = computed(
  () =>
    !!crop.value && (cropVersion.value > 0 || persistence.pending.value || unsavedResolution.value),
);
const rect = computed(
  () =>
    crop.value &&
    (hasCrop.value ? framePlacement(crop.value).crop_px : [0, 0, ...crop.value.source]),
);
const outside = computed(
  () => hasCrop.value && crop.value && needsOutpaint(crop.value.source, crop.value.rect),
);
const language = ref(localStorage.getItem('frame-caption-language') === 'ru' ? 'ru' : 'en');
const key = 'frame-caption-request:' + props.asset;
type Request = { id: string; frameVersion: number; artifact?: string };
const job = ref<Request | null>(null);
const running = ref(false),
  applying = ref(false),
  suggestion = ref(''),
  message = ref(''),
  failed = ref(false);
const stale = computed(
  () =>
    job.value &&
    (job.value.artifact !== captionFrame.value?.frame_artifact_id ||
      (!job.value.artifact &&
        (cropVersion.value !== job.value.frameVersion ||
          persistence.pending.value ||
          unsavedResolution.value))),
);
const reconnect = ref(false);
const waitingForGpu = ref(false);
const generateLabel = computed(() => {
  if (running.value) {
    return waitingForGpu.value ? 'Ожидаем освобождения GPU' : 'Получаем подпись…';
  }
  return reconnect.value ? 'Проверить состояние' : 'Получить подпись';
});
let timer: ReturnType<typeof setTimeout>;
let closed = false;
const phases: Record<string, string> = {
  queued: 'В очереди LM Studio…',
  waiting_resource: 'Ожидаем свободную модель…',
  running: 'Модель описывает кадр…',
  retry_wait: 'Ожидаем повторной попытки…',
  paused: 'Задание на паузе.',
  publishing: 'Получаем текст…',
};
async function observe(request: Request) {
  reconnect.value = false;
  try {
    const data = await apiData<{
      status: string;
      gpu_wait_message: string | null;
      error_message: string | null;
      result: { caption: string } | null;
    }>('lm-requests/' + request.id);
    if (closed || job.value?.id !== request.id) {
      return;
    }
    waitingForGpu.value = !!data.gpu_wait_message;
    if (data.result?.caption) {
      suggestion.value = data.result.caption;
      message.value = '';
      running.value = false;
    } else if (['failed', 'skipped', 'cancelled'].includes(data.status)) {
      sessionStorage.removeItem(key);
      job.value = null;
      message.value =
        data.error_message ??
        (data.status === 'cancelled' ? 'Запрос отменён.' : 'Не удалось получить подпись.');
      running.value = false;
      failed.value = true;
    } else {
      message.value = data.gpu_wait_message ?? phases[data.status] ?? 'Ожидаем результат…';
      timer = setTimeout(() => observe(request), 1500);
    }
  } catch (e) {
    if (!closed) {
      failed.value = true;
      reconnect.value = true;
      message.value = e instanceof Error ? e.message : 'Не удалось проверить запрос.';
      running.value = false;
    }
  }
}
async function generate() {
  if (running.value || applying.value || props.disabled) {
    return;
  }
  running.value = true;
  failed.value = false;
  if (reconnect.value && job.value) {
    await observe(job.value);
    return;
  }
  message.value = 'Готовим изображение…';
  try {
    if (!(await saveForProcessing())) {
      throw new Error('Сначала сохраните изменения рамки.');
    }
    const frameVersion = cropVersion.value;
    const selection = captionFrame.value;
    localStorage.setItem('frame-caption-language', language.value);
    const { id } = await createOnce<{ id: string }>('images/' + props.asset + '/generate-caption', {
      frame_crop_version: frameVersion,
      ...selection,
      language: language.value,
      goal: 'character',
      detail: 'short',
      format: 'sentence',
    });
    const request = { id, frameVersion, artifact: selection?.frame_artifact_id };
    sessionStorage.setItem(key, JSON.stringify(request));
    if (closed) {
      return;
    }
    suggestion.value = '';
    job.value = request;
    await observe(request);
  } catch (e) {
    if (!closed) {
      running.value = false;
      failed.value = true;
      message.value =
        e instanceof ApiResponseError && e.status === 409
          ? 'Сохранённая рамка изменилась. Откройте кадр заново, чтобы увидеть актуальные границы.'
          : e instanceof Error
            ? e.message
            : 'Не удалось запустить генерацию.';
    }
  }
}
async function accept() {
  if (!job.value || stale.value || applying.value || props.disabled) {
    return;
  }
  applying.value = true;
  try {
    await props.apply(job.value.id);
    sessionStorage.removeItem(key);
    job.value = null;
    suggestion.value = '';
    failed.value = false;
    message.value = 'Подпись применена.';
  } catch (e) {
    failed.value = true;
    message.value = e instanceof Error ? e.message : 'Не удалось применить подпись.';
  } finally {
    applying.value = false;
  }
}
onMounted(() => {
  const saved = sessionStorage.getItem(key);
  if (saved) {
    job.value = JSON.parse(saved) as Request;
    running.value = true;
    void observe(job.value);
  }
});
onBeforeUnmount(() => {
  closed = true;
  clearTimeout(timer);
});
</script>
<template>
  <section class="generation">
    <div class="section-title">
      <Sparkles :size="16" />
      <h3>LM Studio</h3>
    </div>
    <div class="input-frame">
      <img
        v-if="captionFrame"
        :src="'/api/media/' + captionFrame.frame_artifact_id"
        alt=""
      />
      <svg
        v-else-if="rect && normalized && crop"
        :viewBox="rect.join(' ')"
        preserveAspectRatio="xMidYMid meet"
        aria-hidden="true"
      >
        <defs>
          <clipPath :id="clipId">
            <rect
              :x="rect[0]"
              :y="rect[1]"
              :width="rect[2]"
              :height="rect[3]"
            />
          </clipPath>
        </defs>
        <image
          :clip-path="'url(#' + clipId + ')'"
          :href="'/api/media/' + normalized"
          :width="crop.source[0]"
          :height="crop.source[1]"
        /></svg
      ><Scan
        v-else
        :size="20"
      />
      <div>
        <small>Изображение для описания</small
        ><strong>{{
          captionFrameLoading
            ? 'Загрузка кадра…'
            : captionFrame
              ? 'Готовый кадр'
              : hasCrop
                ? 'Область внутри рамки'
                : 'Весь исходник'
        }}</strong
        ><small v-if="captionFrame && crop">{{ crop.target.join(' × ') }} пикс.</small>
        <small v-else-if="rect">{{ rect[2] }} × {{ rect[3] }} пикс.</small>
      </div>
    </div>
    <p
      v-if="outside && !captionFrame && !captionFrameLoading"
      class="note"
    >
      За краями исходника нет пикселей. Модель увидит видимую часть внутри рамки.
    </p>
    <label class="language"
      >Язык подписи<AppSelect
        v-model="language"
        :disabled="running"
      >
        <option value="en">Английский</option>
        <option value="ru">Русский</option>
      </AppSelect></label
    >
    <button
      class="primary generate"
      type="button"
      :disabled="!normalized || captionFrameLoading || disabled || running || applying"
      @click="generate"
    >
      <Sparkles :size="15" />{{ generateLabel }}
    </button>
    <p
      v-if="message"
      :role="failed ? 'alert' : 'status'"
      class="note"
    >
      {{ message }}
    </p>
    <RouterLink
      v-if="failed || waitingForGpu"
      :to="{ name: 'lmstudio', params: { collection } }"
      >Настройки LM Studio</RouterLink
    >
    <div
      v-if="suggestion"
      class="proposal"
    >
      <strong>Предложение модели</strong>
      <p>{{ suggestion }}</p>
      <p
        v-if="stale"
        role="status"
      >
        Изображение изменилось. Запросите новое описание.
      </p>
      <button
        class="secondary"
        type="button"
        :disabled="disabled || running || applying || !!stale"
        @click="accept"
      >
        Использовать подпись
      </button>
    </div>
  </section>
</template>
<style scoped>
.generation {
  display: grid;
  gap: 10px;
  color: var(--ink);
  font-size: 0.85rem;
}
.section-title,
.generate,
.language {
  display: flex;
  align-items: center;
  gap: 8px;
}
.section-title {
  color: #624788;
}
.section-title h3 {
  margin: 0;
  color: var(--ink);
  font-size: 0.94rem;
}
.input-frame {
  display: flex;
  align-items: center;
  gap: 11px;
  background: #f4f1f7;
  border-radius: 9px;
  padding: 8px;
}
.input-frame svg,
.input-frame img {
  width: 48px;
  height: 45px;
  flex: none;
  border-radius: 5px;
  background: #322d39;
  overflow: hidden;
  object-fit: contain;
}
.input-frame div {
  display: grid;
  gap: 2px;
}
.input-frame small,
.note,
.language {
  color: var(--muted);
}
.language {
  justify-content: space-between;
}
.language select {
  min-width: 0;
  max-width: 60%;
}
.generate {
  justify-content: center;
  min-height: 36px;
}
.note,
.proposal p {
  margin: 0;
  line-height: 1.45;
}
.proposal {
  background: #f5eefb;
  border: 1px solid #dcd0e8;
  border-radius: 9px;
  padding: 11px;
  display: grid;
  gap: 8px;
}
.proposal p {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
