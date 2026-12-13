<script setup lang="ts">
import { ref, watch } from 'vue';
import { apiData, errorText } from '../../../shared/api/apiData';
const props = defineProps<{ draft: string; item: string; version: number }>();
type Preview = {
  source: number[];
  resize: number[];
  crop: number[];
  protection_safe: boolean;
  upscale: boolean;
  artifact_id: string;
  identity: boolean;
};
const view = ref<Preview | null>(null),
  message = ref('');
watch(
  () => [props.item, props.version],
  () => {
    view.value = null;
    message.value = '';
    void load();
  },
  { immediate: true },
);
async function load() {
  const item = props.item,
    version = props.version;
  try {
    const data = await apiData<Preview | null>(
      'drafts/' + props.draft + '/items/' + item + '/trainer-preview',
    );
    if (item !== props.item || version !== props.version) {
      return;
    }
    view.value = data;
    message.value = data ? '' : 'Дождитесь итогового изображения.';
  } catch (e) {
    message.value = errorText(e);
  }
}
</script>
<template>
  <section>
    <h3>Кадр в AI Toolkit · FLUX.2 Klein 4B</h3>
    <template v-if="view"
      ><svg
        :viewBox="view.crop.join(' ')"
        width="100%"
        height="220"
        aria-label="Окончательный crop тренера"
      >
        <image
          :href="'/api/media/' + view.artifact_id"
          :width="view.resize[0]"
          :height="view.resize[1]"
          preserveAspectRatio="none"
        />
      </svg>
      <p>
        Исходник {{ view.source.join(' × ') }} · resize {{ view.resize.join(' × ') }} · crop [{{
          view.crop.join(', ')
        }}].
        {{
          view.identity
            ? 'Тренер сохраняет все пиксели.'
            : 'Тренер изменит геометрию. Подготовьте кадр в размере bucket.'
        }}
      </p>
      <p v-if="!view.protection_safe">Кадрирование срезает защиту.</p>
      <p v-if="view.upscale">Тренер увеличивает изображение.</p></template
    >
    <p
      v-if="message"
      role="status"
    >
      {{ message }}
      <button
        class="secondary"
        type="button"
        @click="load"
      >
        Обновить
      </button>
    </p>
    <p
      v-else-if="!view"
      role="status"
    >
      Загружаем предпросмотр…
    </p>
  </section>
</template>
