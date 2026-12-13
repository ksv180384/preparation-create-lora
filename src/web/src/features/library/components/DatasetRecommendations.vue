<script setup lang="ts">
import { ref } from 'vue';
import { apiFetch } from '../../../shared/api/apiFetch';
const props = defineProps<{
  collection: string;
  selected: string[];
  frames: { id: string; name: string }[];
}>();
const emit = defineEmits<{ select: [ids: string[]] }>();
type Variant = { ids: string[]; coverage: Record<string, number>; reasons: Record<string, string> };
const names = { compact: 'Компактный', balanced: 'Сбалансированный', diverse: 'Разнообразный' };
const explanations = {
  compact: 'По представителю разных сочетаний признаков.',
  balanced: 'Больше примеров для каждого признака.',
  diverse: 'Больше подходящих кадров в пределах лимита.',
};
const variants = ref<Partial<Record<keyof typeof names, Variant>>>({});
const limit = ref(40),
  keep = ref(true),
  message = ref(''),
  busy = ref(false);
const label = (id: string) => props.frames.find((f) => f.id === id)?.name ?? id;
async function compare() {
  if (busy.value) {
    return;
  }
  busy.value = true;
  message.value = '';
  variants.value = {};
  try {
    const response = await apiFetch(`/api/collections/${props.collection}/recommendations`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ limit: limit.value, pinned: keep.value ? props.selected : [] }),
    });
    if (!response.ok) {
      throw new Error('Не удалось рассчитать рекомендации.');
    }
    variants.value = (await response.json()).variants;
  } catch {
    message.value = 'Не удалось рассчитать варианты. Попробуйте ещё раз.';
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <section
    class="selection-plans"
    aria-label="Подбор набора"
  >
    <h3>Подбор набора</h3>
    <p>
      Студия предложит три состава из исходников с проверенным качеством. Выбранный вариант
      откроется в окне «Новый набор».
    </p>
    <form
      class="settings"
      @submit.prevent="compare"
      @input="variants = {}"
    >
      <label class="limit"
        >Максимум кадров<input
          v-model.number="limit"
          type="number"
          min="1"
          max="2000"
          required
          :disabled="busy"
      /></label>
      <label
        ><input
          v-model="keep"
          type="checkbox"
          :disabled="busy"
        />
        Сначала выбранные в галерее ({{ selected.length }})</label
      >
      <button
        class="primary"
        :disabled="busy"
      >
        {{ busy ? 'Подбираем…' : 'Сравнить варианты' }}
      </button>
    </form>
    <p
      v-if="message"
      role="alert"
    >
      {{ message }}
    </p>
    <div
      v-if="Object.keys(variants).length"
      class="variants"
    >
      <article
        v-for="(title, key) in names"
        :key="key"
      >
        <template v-if="variants[key]">
          <h4>{{ title }}</h4>
          <strong>Кадров {{ variants[key].ids.length }}</strong>
          <p>{{ explanations[key] }}</p>
          <button
            type="button"
            class="secondary"
            :disabled="!variants[key].ids.length"
            @click="emit('select', variants[key].ids)"
          >
            Выбрать этот состав
          </button>
          <details>
            <summary>Как выбраны кадры</summary>
            <ul>
              <li
                v-for="(reason, id) in variants[key].reasons"
                :key="id"
              >
                <b>{{ label(String(id)) }}</b
                ><span
                  >{{ variants[key].ids.includes(String(id)) ? 'В составе' : 'Пропущен' }} ·
                  {{ reason }}</span
                >
              </li>
            </ul>
          </details>
        </template>
      </article>
    </div>
  </section>
</template>
<style scoped>
h3,
h4,
p {
  margin: 0;
}
h3 {
  font-size: 1.04rem;
}
p {
  color: var(--muted);
  line-height: 1.5;
  font-size: 0.86rem;
  margin: 5px 0;
}
.settings {
  display: flex;
  align-items: end;
  gap: 14px;
  flex-wrap: wrap;
  margin: 15px 0;
  padding: 14px;
  background: #f7f5fa;
  border-radius: 10px;
}
.settings label {
  font-size: 0.84rem;
}
.limit {
  display: grid;
  gap: 4px;
}
.limit input {
  max-width: 9em;
}
.settings label:not(.limit) {
  align-self: center;
}
.variants {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(230px, 100%), 1fr));
  align-items: start;
  gap: 10px;
}
article {
  display: grid;
  justify-items: start;
  gap: 8px;
  min-width: 0;
  padding: 15px;
  border: 1px solid var(--line);
  border-radius: 11px;
}
article strong {
  color: #65467d;
}
summary {
  cursor: pointer;
  font-size: 0.82rem;
}
ul {
  list-style: none;
  padding: 0;
  margin: 6px 0;
  font-size: 0.8rem;
}
li {
  display: grid;
  gap: 2px;
  overflow-wrap: anywhere;
  padding: 6px 0;
}
li span {
  color: var(--muted);
}
</style>
