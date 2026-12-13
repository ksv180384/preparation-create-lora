<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { computed, onMounted } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { Image as ImageIcon } from 'lucide-vue-next';
import { needsOutpaint } from './cropFrame';
import { useMaskCropTools } from './maskCropTools';
import { outpaintStatus } from './outpaintStatus';
import RedrawBackgroundButton from './RedrawBackgroundButton.vue';
import ApplyFrameToDraft from './ApplyFrameToDraft.vue';
import FramePreview from './FramePreview.vue';

const props = defineProps<{
  name: string;
  approveMask: () => Promise<boolean | undefined> | undefined;
  apply?: (item: string, artifact: string | null) => Promise<string>;
  result?: {
    artifact: string | null;
    state: string | null;
    loading: boolean;
    error: string;
    choices: { item: string; name: string }[];
    choice: string;
    savedLink?: RouteLocationRaw;
    fixed: boolean;
    review: string | null;
    canAccept: boolean;
    redraw?: () => void;
    busy: boolean;
    warning: string;
  };
}>();
const emit = defineEmits<{ refresh: []; mask: []; choose: [item: string] }>();
const { crop, normalized } = useMaskCropTools();
const outside = computed(() => crop.value && needsOutpaint(crop.value.source, crop.value.rect));
const status = computed(() => (props.result?.state ? outpaintStatus(props.result.state) : null));
const message = computed(() => {
  const view = props.result;
  if (!crop.value) {
    return 'Для просмотра нужен подготовленный исходник.';
  }
  if (view?.error) {
    return view.error;
  }
  if (status.value) {
    return status.value.label;
  }
  if (!view || view.loading) {
    return 'Загружаем результат…';
  }
  return !view.choice && view.choices.length
    ? 'Выберите набор для просмотра результата.'
    : 'Фон ещё не дорисован';
});
onMounted(() => emit('refresh'));
</script>
<template>
  <section
    class="frame-result"
    aria-label="Результат обработки"
  >
    <header>
      <strong>{{ outside ? 'Кадр с дорисовкой' : 'Обрезанный кадр' }}</strong>
      <small v-if="crop">{{ crop.target.join(' × ') }} пикс.</small>
      <label
        v-if="
          outside &&
          result &&
          !result.fixed &&
          (result.choices.length > 1 || (result.choices.length && result.choice === 'new'))
        "
      >
        Вариант из набора
        <AppSelect
          :model-value="result.choice"
          @change="emit('choose', ($event.target as HTMLSelectElement).value)"
        >
          <option
            value=""
            disabled
          >
            Выберите набор
          </option>
          <option
            v-if="result.choice === 'new'"
            value="new"
          >
            Новый черновик
          </option>
          <option
            v-for="d in result.choices"
            :key="d.item"
            :value="d.item"
          >
            {{ d.name }}
          </option>
        </AppSelect>
      </label>
      <RedrawBackgroundButton
        v-if="outside && result?.redraw"
        :busy="result.busy"
        :accepted="result.state === 'accepted'"
        @click="result.redraw()"
      />
      <template v-if="result?.savedLink">
        <small>{{ status?.label }}</small>
        <RouterLink :to="result.savedLink">Открыть кадр в наборе</RouterLink>
      </template>
      <ApplyFrameToDraft
        v-else-if="
          crop &&
          normalized &&
          result &&
          apply &&
          !result.loading &&
          !result.error &&
          (!outside || result.artifact)
        "
        :choices="result.choices"
        :choice="result.choice"
        :fixed="result.fixed"
        :outside="!!outside"
        :artifact="result.artifact"
        :accepted="!!outside && result.state === 'accepted'"
        :review="result.review"
        :can-accept="result.canAccept"
        :warning="result.warning"
        :apply="apply"
        @mask="emit('mask')"
        :approve-mask="approveMask"
      />
    </header>
    <p
      v-if="crop && result?.error && (!outside || result.artifact)"
      role="alert"
      class="load-error"
    >
      {{ result.error }}
      <button
        type="button"
        class="secondary"
        @click="emit('refresh')"
      >
        Повторить загрузку
      </button>
    </p>
    <FramePreview
      v-if="result?.artifact"
      :key="result.artifact"
      :asset="result.artifact"
      :name="'Результат · ' + name"
      :loading="false"
    />
    <FramePreview
      v-else-if="crop && normalized && !outside"
      :asset="normalized"
      :crop="crop"
      :name="'Кадр после обрезки · ' + name"
      :loading="false"
    />
    <div
      v-else
      class="result-empty"
    >
      <ImageIcon
        :size="30"
        aria-hidden="true"
      />
      <p role="status">{{ message }}</p>
      <small v-if="status && !status.terminal"
        >Готовое изображение появится здесь автоматически.</small
      >
      <button
        v-if="result?.error"
        type="button"
        class="secondary"
        @click="emit('refresh')"
      >
        Повторить загрузку
      </button>
      <button
        v-else-if="
          outside && result && !result.redraw && !result.loading && (!status || status.terminal)
        "
        type="button"
        class="secondary"
        @click="emit('mask')"
      >
        К инструментам маски
      </button>
      <button
        v-else-if="!crop"
        class="secondary"
        type="button"
        @click="emit('mask')"
      >
        К исходнику
      </button>
    </div>
  </section>
</template>
<style scoped>
.frame-result {
  display: flex;
  flex-direction: column;
  min-height: 260px;
  height: 100%;
  background: white;
}
header {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px 14px;
  padding: 10px 16px;
}
header small {
  color: var(--muted);
  font-variant-numeric: tabular-nums;
}
.load-error {
  margin: 0;
  padding: 4px 16px 10px;
}
label {
  margin-inline-start: auto;
  display: flex;
  align-items: center;
  gap: 7px;
}
select {
  max-width: min(230px, 60vw);
}
.frame-result :deep(.viewer),
.result-empty {
  flex: 1;
  min-height: 0;
}
.result-empty {
  display: grid;
  place-items: center;
  background: #272431;
  color: #eeeaf5;
  align-content: center;
  gap: 12px;
  text-align: center;
  padding: 18px;
}
.result-empty p {
  margin: 0;
}
.result-empty small {
  color: #d3cbde;
}
</style>
