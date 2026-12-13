<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import PageHeading from '../../../shared/ui/PageHeading.vue';
import ContextHint from '../../../shared/ui/ContextHint.vue';
import { statusLabel } from '../../jobs/jobPresentation';
import ComfySettings from '../components/ComfySettings.vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { apiData, errorText } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';
const props = defineProps<{ collection: string }>();
type Settings = {
  base_url: string;
  native_url: string | null;
  model: string;
  timeout: number;
  version: number;
  has_token: boolean;
  confirmed_external_url: string | null;
};
type Result = {
  status: string;
  error_message: string | null;
  result: {
    api: string;
    models: string[];
    latency_ms: number;
    loaded: string;
    vision_capability: string;
    description?: string;
    actual_model?: string;
  } | null;
};
const value = ref<Settings>({
    base_url: '',
    native_url: '',
    model: '',
    timeout: 180,
    version: 0,
    has_token: false,
    confirmed_external_url: null,
  }),
  token = ref(''),
  clear = ref(false),
  message = ref(''),
  result = ref<Result | null>(null),
  busy = ref(false);
const frames = ref<{ id: string; original_name: string; normalized_id: string | null }[]>([]),
  asset = ref('');
const externalUrl = computed(() => {
  try {
    const url = new URL(value.value.base_url);
    if (['localhost', '127.0.0.1', '[::1]', 'host.docker.internal'].includes(url.hostname)) {
      return '';
    }
    return value.value.base_url.replace(/\/+$/, '');
  } catch {
    return '';
  }
});
let timer: ReturnType<typeof setTimeout>;
let closed = false;
type Recovery = {
  until: string | null;
  uncertain: string | null;
  auto_check: boolean;
  error_message: string | null;
  paused: boolean;
};
const recovery = ref<Recovery | null>(null),
  stopped = ref(false);
let pulse: ReturnType<typeof setTimeout>;
async function recoverState() {
  try {
    const state = await apiData<Recovery>('integrations/lm-studio/state');
    if (recovery.value?.uncertain !== state.uncertain) {
      stopped.value = false;
    }
    recovery.value = state;
  } catch (e) {
    message.value = errorText(e);
  } finally {
    if (!closed) {
      pulse = setTimeout(recoverState, 4000);
    }
  }
}
async function release() {
  if (!stopped.value || !recovery.value?.uncertain) {
    return;
  }
  try {
    await apiData('attempts/' + recovery.value.uncertain + '/confirm-stopped', 'POST', {
      confirmed: true,
    });
    stopped.value = false;
    clearTimeout(pulse);
    await recoverState();
  } catch (e) {
    message.value = errorText(e);
  }
}
onMounted(async () => {
  try {
    await openSession();
    void recoverState();
    value.value = await apiData<Settings>('integrations/lm-studio');
    frames.value = (
      await apiData<typeof frames.value>('collections/' + props.collection + '/images')
    ).filter((x) => x.normalized_id);
    asset.value = frames.value[0]?.id ?? '';
  } catch (e) {
    message.value = errorText(e);
  }
});
onUnmounted(() => {
  closed = true;
  clearTimeout(timer);
  clearTimeout(pulse);
});
async function save() {
  busy.value = true;
  try {
    const v = value.value;
    value.value = await apiData<Settings>('integrations/lm-studio', 'PUT', {
      base_url: v.base_url,
      confirmed_external_url: v.confirmed_external_url,
      native_url: v.native_url,
      model: v.model,
      timeout: v.timeout,
      expected_version: v.version,
      ...(token.value || clear.value ? { token: token.value || null } : {}),
    });
    token.value = '';
    clear.value = false;
    message.value = 'Настройки сохранены';
  } catch (e) {
    message.value = errorText(e);
  } finally {
    busy.value = false;
  }
}
async function observe(id: string) {
  if (closed) {
    return;
  }
  try {
    result.value = await apiData<Result>('lm-requests/' + id);
    if (!['succeeded', 'failed', 'cancelled'].includes(result.value.status)) {
      timer = setTimeout(() => observe(id), 1000);
    } else {
      busy.value = false;
    }
  } catch (e) {
    message.value = errorText(e);
    busy.value = false;
  }
}
async function check(vision = false) {
  busy.value = true;
  message.value = '';
  try {
    const job = await apiData<{ id: string }>(
      'collections/' + props.collection + '/lm-studio/' + (vision ? 'vision' : 'check'),
      'POST',
      vision ? { asset_id: asset.value } : {},
    );
    await observe(job.id);
  } catch (e) {
    message.value = errorText(e);
    busy.value = false;
  }
}
</script>
<template>
  <section>
    <PageHeading
      title="Модельные сервисы"
      description="Подключите сервисы для подписей и расширения фона. Здесь же можно проверить их доступность."
    />
    <ComfySettings />
    <h2>LM Studio</h2>
    <form
      class="panel panel-body"
      @submit.prevent="save"
    >
      <ContextHint title="Какой адрес указать для LM Studio?"
        >Адрес должен открываться из контейнера worker. Для LM Studio на хосте Docker Desktop обычно
        подходит http://host.docker.internal:1234/v1. Укажите порт, который показывает ваш сервер LM
        Studio.</ContextHint
      >
      <label class="field"
        >Адрес OpenAI-совместимого API<input
          v-model="value.base_url"
          @input="value.confirmed_external_url = null"
          type="url"
          required /></label
      ><label class="field"
        >Адрес native API<input
          v-model="value.native_url"
          type="url"
          placeholder="Автоматически" /></label
      ><label class="field"
        >Модель<input
          v-model="value.model"
          required /></label
      ><label class="field"
        >Тайм-аут, секунд<input
          v-model.number="value.timeout"
          type="number"
          min="5"
          max="600" /></label
      ><label class="field"
        >Токен<input
          v-model="token"
          autocomplete="new-password"
          type="password"
          :placeholder="value.has_token ? 'Сохранён' : 'Необязательно'" /></label
      ><label v-if="value.has_token"
        ><input
          v-model="clear"
          type="checkbox"
        />Удалить сохранённый токен</label
      ><label
        v-if="externalUrl"
        class="field"
      >
        <span
          ><input
            type="checkbox"
            :checked="value.confirmed_external_url === externalUrl"
            @change="
              value.confirmed_external_url = ($event.target as HTMLInputElement).checked
                ? externalUrl
                : null
            "
          />
          Разрешаю отправлять изображения, текст запросов и заданный токен на
          {{ externalUrl }}</span
        ></label
      ><button
        class="primary"
        :disabled="busy || (!!externalUrl && value.confirmed_external_url !== externalUrl)"
      >
        Сохранить настройки
      </button>
    </form>
    <section class="panel panel-body">
      <button
        class="secondary"
        :disabled="busy || !value.version"
        @click="check(false)"
      >
        Проверить подключение</button
      ><label class="field"
        >Кадр для vision-проверки<AppSelect v-model="asset">
          <option
            v-for="f in frames"
            :key="f.id"
            :value="f.id"
          >
            {{ f.original_name }}
          </option>
        </AppSelect></label
      ><button
        class="secondary"
        :disabled="busy || !asset || !value.version"
        @click="check(true)"
      >
        Проверить изображение
      </button>
      <p v-if="result">Состояние: {{ statusLabel(result.status) }} {{ result.error_message }}</p>
      <div v-if="result?.result">
        <p>API доступен · {{ result.result.latency_ms }} мс</p>
        <p>Модели: {{ result.result.models.join(', ') }}</p>
        <p>
          Модель загружена: {{ result.result.loaded }} · Поддержка изображений:
          {{ result.result.vision_capability }}
        </p>
        <p v-if="result.result.description">
          {{ result.result.actual_model }} · {{ result.result.description }}
        </p>
      </div>
    </section>
    <article
      v-if="recovery?.uncertain || recovery?.until"
      class="panel panel-body"
    >
      <p v-if="recovery.uncertain">
        {{
          recovery.auto_check
            ? 'Студия проверяет состояние LM Studio и очередь ComfyUI. Очередь продолжится после подтверждения простоя.'
            : 'GPU ожидает подтверждения остановки.'
        }}
        {{ recovery.error_message }}
        <label
          ><input
            v-model="stopped"
            type="checkbox"
          />Я проверил в LM Studio, что вычисление остановлено</label
        >
        <button
          class="secondary"
          :disabled="!stopped"
          @click="release"
        >
          Освободить GPU
        </button>
      </p>
      <p v-if="recovery.until">
        {{
          recovery.paused
            ? 'Исправьте подключение и запустите проверку.'
            : 'Пауза запросов до ' + recovery.until
        }}
      </p>
    </article>
    <p role="status">{{ message }}</p>
  </section>
</template>
