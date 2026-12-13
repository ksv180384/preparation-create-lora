<script setup lang="ts">
import { ref } from 'vue';
import { apiFetch } from '../../../shared/api/apiFetch';
import type { AnalysisFrame } from '../api/collectionAnalysis';
import AnalysisThumbnail from './AnalysisThumbnail.vue';
const props = defineProps<{ frame: AnalysisFrame; frames: AnalysisFrame[] }>();
const emit = defineEmits<{ changed: [] }>();
const error = ref('');
const busy = ref(false);
async function mark(change: { reference?: boolean; verdict?: string }) {
  if (busy.value) {
    return;
  }
  busy.value = true;
  try {
    const response = await apiFetch(`/api/images/${props.frame.id}/similarity`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ expected_version: props.frame.version, ...change }),
    });
    if (!response.ok) {
      if (response.status === 409) {
        emit('changed');
      }
      throw new Error('Обновите результаты и повторите.');
    }
    emit('changed');
    error.value = '';
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось сохранить решение.';
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div class="similarity">
    <p>
      {{
        frame.reference
          ? 'Этот кадр служит образцом персонажа для сравнения.'
          : 'Эталон — кадр, по которому остальные изображения сравниваются с персонажем.'
      }}
    </p>
    <button
      class="secondary"
      :disabled="busy"
      @click="mark({ reference: !frame.reference })"
    >
      {{ frame.reference ? 'Убрать из эталонов' : 'Выбрать эталоном' }}
    </button>
    <template v-if="frame.similarity"
      ><div class="reference-pair">
        <figure
          v-for="(it, index) in [frame, frames.find((row) => row.id === frame.similarity?.id)]"
          :key="it?.id"
        >
          <AnalysisThumbnail
            :thumbnail="it?.thumbnail ?? null"
            contain
          />
          <figcaption>
            <b>{{ index ? 'Ближайший эталон' : 'Выбранный кадр' }}</b
            >{{ it?.name }}
          </figcaption>
        </figure>
      </div>
      <p>
        Сходство {{ frame.similarity.kind === 'face' ? 'по области лица' : 'по всему кадру' }} ·
        {{ Math.round(frame.similarity.score * 100) }}%
      </p>
      <button
        class="secondary"
        :disabled="busy"
        @click="mark({ verdict: 'same' })"
      >
        Тот же персонаж</button
      ><button
        class="secondary"
        :disabled="busy"
        @click="mark({ verdict: 'different' })"
      >
        Другой персонаж
      </button></template
    >
    <p v-if="!frame.similarity && !frame.reference">
      {{
        frames.some((row) => row.reference)
          ? 'Сравнение с эталоном пока недоступно. Запустите проверку «Сходство с эталоном».'
          : 'В коллекции пока нет эталонов. Выберите кадр с хорошо видимым персонажем.'
      }}
    </p>
    <p v-if="frame.similarity_review">
      Ручное решение ·
      {{ frame.similarity_review === 'same' ? 'тот же персонаж' : 'другой персонаж' }}
    </p>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
  </div>
</template>
<style scoped>
.similarity {
  display: flex;
  flex-wrap: wrap;
  align-items: start;
  gap: 9px;
}
p,
.reference-pair {
  flex-basis: 100%;
  margin: 0;
  font-size: 0.86rem;
  line-height: 1.5;
}
.reference-pair {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}
figure {
  margin: 0;
  min-width: 0;
}
.analysis-thumb {
  display: block;
  width: 100%;
  height: 130px;
  background: #f3f0f5;
  border-radius: 8px;
}
figcaption {
  display: grid;
  overflow-wrap: anywhere;
  font-size: 0.78rem;
}
</style>
