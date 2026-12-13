<script setup lang="ts">
import { ref, watch } from 'vue';
import { apiFetch } from '../../../shared/api/apiFetch';
import { suggestedCount, type PersonCountDecision } from '../api/personCount';
const props = defineProps<{
  id: string;
  version: number;
  decision: PersonCountDecision;
  expanded?: boolean;
  boxes: { box: number[]; confidence: number }[];
  thumbnail: string | null;
}>();
const emit = defineEmits<{ changed: [previousVersion: number]; conflict: [] }>();
const count = ref<number | ''>(suggestedCount(props.decision)),
  reason = ref(''),
  error = ref(''),
  busy = ref(false);
const countEdited = ref(false);
watch(
  () => props.decision,
  (decision) => {
    if (!countEdited.value) {
      count.value = suggestedCount(decision);
    }
  },
);
function closeEditor() {
  countEdited.value = false;
  count.value = suggestedCount(props.decision);
  reason.value = '';
  error.value = '';
}
const labels: Record<string, string> = {
  single: 'Один персонаж',
  unchecked: 'Без анализа',
  needs_review: 'Нужна проверка',
  MULTIPLE_PEOPLE: 'Несколько персонажей',
  NO_PERSON: 'Персонаж отсутствует',
};
async function save(undo = false) {
  if (busy.value) {
    return;
  }
  busy.value = true;
  error.value = '';
  const expected = props.version;
  try {
    const response = await apiFetch(`/api/images/${props.id}/person-count${undo ? '/undo' : ''}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        expected_version: expected,
        corrected_person_count: count.value,
        reason: reason.value,
      }),
    });
    if (response.status === 409) {
      emit('conflict');
      throw new Error('Кадр изменился. Сверьте число персонажей и сохраните ещё раз.');
    }
    if (!response.ok) {
      throw new Error('Не удалось сохранить решение. Попробуйте ещё раз.');
    }
    const saved = (await response.json()) as PersonCountDecision;
    closeEditor();
    count.value = suggestedCount(saved);
    emit('changed', expected);
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось сохранить решение.';
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <component :is="expanded ? 'div' : 'details'">
    <summary v-if="!expanded">{{ labels[decision.decision] }}</summary>
    <div
      v-if="thumbnail"
      class="detection-preview"
    >
      <img
        :src="'/api/media/' + thumbnail"
        alt="Исходник для проверки персонажей"
      />
      <svg
        v-if="boxes.length"
        viewBox="0 0 1 1"
        preserveAspectRatio="none"
        role="img"
        aria-label="Области детекции"
      >
        <g
          v-for="(b, i) in boxes"
          :key="i"
        >
          <rect
            :x="b.box[0]"
            :y="b.box[1]"
            :width="b.box[2] - b.box[0]"
            :height="b.box[3] - b.box[1]"
            fill="none"
            stroke="#ffe443"
            stroke-width=".012"
          />
          <text
            :x="b.box[0] + 0.01"
            :y="Math.min(0.98, b.box[1] + 0.075)"
            font-size=".075"
            fill="white"
            stroke="#161616"
            stroke-width=".012"
            paint-order="stroke"
          >
            {{ i + 1 }}
          </text>
        </g>
      </svg>
    </div>
    <p v-if="decision.corrected">
      По ручной проверке · {{ decision.count }}. {{ decision.reason }}
    </p>
    <p v-else-if="decision.automatic === 'unchecked'">
      Результата автоматического подсчёта пока нет.
    </p>
    <p v-else>Решение детектора · {{ labels[decision.automatic] }}</p>
    <p v-if="decision.detected_count && decision.detected_count !== decision.count">
      Автомаска нашла {{ decision.detected_count }}. Сейчас указано {{ decision.count }}.
    </p>
    <form
      class="count-fields"
      @submit.prevent="save()"
    >
      <label
        >Число персонажей<input
          v-model.number="count"
          @input="countEdited = true"
          type="number"
          :disabled="busy"
          min="0"
          max="1024"
          placeholder="0, 1, 2…"
          required
      /></label>
      <label
        >Что вы видите в кадре?<input
          v-model.trim="reason"
          :disabled="busy"
          @input="countEdited = true"
          placeholder="Например, второй силуэт — отражение"
          required
          maxlength="1000"
      /></label>
      <button
        class="primary"
        :disabled="busy || count === '' || !reason"
      >
        {{ busy ? 'Сохранение…' : 'Сохранить результат' }}
      </button>
    </form>
    <button
      v-if="decision.can_undo"
      class="secondary"
      :disabled="busy"
      @click="save(true)"
    >
      Отменить исправление
    </button>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
  </component>
</template>
<style scoped>
.detection-preview {
  display: inline-block;
  position: relative;
  max-width: 100%;
  overflow: hidden;
  border-radius: 8px;
}
.detection-preview img {
  display: block;
  width: auto;
  height: auto;
  max-width: 100%;
  max-height: 210px;
}
.detection-preview svg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}
.count-fields,
.count-fields label {
  display: grid;
  gap: 6px;
}
.count-fields {
  gap: 14px;
  margin: 14px 0;
}
.count-fields input {
  min-width: 0;
  width: 100%;
}
.count-fields input[type='number'] {
  max-width: 8em;
}
.count-fields button {
  justify-self: start;
}
</style>
