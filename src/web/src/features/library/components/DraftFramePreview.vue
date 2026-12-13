<script setup lang="ts">
import { computed, ref } from 'vue';
import { Brush, Image as ImageIcon } from 'lucide-vue-next';
import type { PixelSize } from './cropFrame';

const props = defineProps<{
  source: string;
  result: string | null;
  collection: string;
  asset: string;
  draft: string;
  item: string;
  locked: boolean;
}>();
const emit = defineEmits<{ sourceSize: [size: PixelSize] }>();
const preferred = ref<'result' | 'source' | 'compare'>('result');
const view = computed(() => (props.result ? preferred.value : 'source'));
const sourceSize = ref('');
const resultSize = ref('');
function measure(event: Event, source: boolean) {
  const image = event.target as HTMLImageElement;
  const size: PixelSize = [image.naturalWidth, image.naturalHeight];
  if (source) {
    sourceSize.value = size.join(' × ');
    emit('sourceSize', size);
  } else {
    resultSize.value = size.join(' × ');
  }
}
</script>
<template>
  <aside
    class="frame-preview"
    aria-label="Предпросмотр кадра"
  >
    <div
      class="switcher"
      role="group"
      aria-label="Изображение для просмотра"
    >
      <button
        type="button"
        :aria-pressed="view === 'result'"
        :disabled="!result"
        @click="preferred = 'result'"
      >
        Кадр набора
      </button>
      <button
        type="button"
        :aria-pressed="view === 'source'"
        @click="preferred = 'source'"
      >
        Исходник
      </button>
      <button
        v-if="result && result !== source"
        type="button"
        :aria-pressed="view === 'compare'"
        @click="preferred = 'compare'"
      >
        Сравнить
      </button>
    </div>
    <figure>
      <div
        class="stage"
        :class="{ paired: view === 'compare' }"
      >
        <img
          v-show="view !== 'result'"
          :src="'/api/media/' + source"
          alt="Исходный кадр"
          @load="measure($event, true)"
        />
        <img
          v-if="result"
          v-show="view !== 'source'"
          :src="'/api/media/' + result"
          alt="Подготовленный кадр"
          @load="measure($event, false)"
        />
      </div>
      <figcaption>
        <ImageIcon
          :size="14"
          aria-hidden="true"
        />
        {{ view === 'compare' ? 'До и после' : view === 'source' ? 'Исходник' : 'Кадр набора' }}
        <span>{{
          view === 'compare'
            ? sourceSize + ' → ' + resultSize
            : view === 'source'
              ? sourceSize
              : resultSize
        }}</span>
      </figcaption>
    </figure>
    <p v-if="!result">Кадр набора появится после обработки.</p>
    <div
      v-if="!locked"
      class="links"
    >
      <RouterLink
        :to="{
          name: 'viewer',
          params: { collection, asset },
          query: { draft, item },
          hash: '#mask',
        }"
        ><Brush :size="15" />Поправить маску</RouterLink
      >
    </div>
    <p v-else>Сохраните правки, чтобы открыть маску.</p>
  </aside>
</template>
<style scoped>
.frame-preview {
  min-width: 0;
  align-self: start;
  position: sticky;
  top: 0;
}
.switcher {
  display: flex;
  padding: 3px;
  border: 1px solid var(--line);
  background: #f0edf3;
  border-radius: 9px;
  gap: 2px;
  margin-bottom: 10px;
}
.switcher button {
  flex: 1;
  min-height: 31px;
  border-radius: 6px;
  color: var(--muted);
  font-size: 0.82rem;
  font-weight: 600;
}
.switcher button[aria-pressed='true'] {
  background: white;
  color: #633d82;
  box-shadow: 0 1px 3px #3020391a;
}
figure {
  margin: 0;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 11px;
  background: white;
}
.stage {
  display: grid;
  height: clamp(180px, 33dvh, 360px);
  background: #2b2830;
}
.stage img {
  grid-area: 1 / 1;
  width: 100%;
  height: 100%;
  min-height: 0;
  object-fit: contain;
}
.stage.paired {
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1px;
}
.stage.paired img {
  grid-area: auto;
}
figcaption,
.links,
.links a {
  display: flex;
  align-items: center;
  gap: 6px;
}
figcaption {
  padding: 8px 10px;
  font-size: 0.76rem;
  color: var(--muted);
}
figcaption span {
  margin-inline-start: auto;
  font-variant-numeric: tabular-nums;
}
.links {
  flex-wrap: wrap;
  gap: 3px 14px;
  margin-top: 8px;
}
.links a {
  min-height: 30px;
  color: #654282;
  font-size: 0.8rem;
  font-weight: 600;
  text-decoration: none;
}
.links a:hover {
  text-decoration: underline;
}
p {
  color: var(--muted);
  font-size: 0.81rem;
  margin: 8px 0 0;
}
@media (max-width: 670px) {
  .frame-preview {
    position: static;
  }
  .stage {
    height: clamp(105px, 19dvh, 160px);
  }
  .switcher {
    width: fit-content;
    margin-bottom: 6px;
  }
  .switcher button {
    flex: auto;
    padding-inline: 10px;
  }
  .links {
    margin-top: 3px;
  }
}
</style>
