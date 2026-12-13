<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { apiFetch } from '../../../shared/api/apiFetch';
import { coverageFields } from '../api/collectionQuality';
const props = defineProps<{ id: string; version: number; tags: Record<string, string> | null }>();
const emit = defineEmits<{ changed: [] }>();
const values = ref<Record<string, string>>({});
const saved = ref<Record<string, string>>({});
const error = ref('');
const busy = ref(false);
const changed = computed(() =>
  Object.keys(coverageFields).some((key) => (values.value[key] ?? '') !== (saved.value[key] ?? '')),
);
const conflict = computed(() =>
  Object.keys(coverageFields).some((key) => (props.tags?.[key] ?? '') !== (saved.value[key] ?? '')),
);
function reset() {
  saved.value = { ...props.tags };
  values.value = { ...props.tags };
  error.value = '';
}
watch(
  () => props.tags,
  () => {
    if (!changed.value) {
      reset();
    }
  },
  { immediate: true },
);
async function save() {
  if (busy.value || conflict.value) {
    return;
  }
  busy.value = true;
  error.value = '';
  try {
    const res = await apiFetch(`/api/images/${props.id}/coverage`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        expected_version: props.version,
        tags: Object.fromEntries(Object.entries(values.value).filter(([, v]) => v.trim())),
      }),
    });
    if (!res.ok) {
      if (res.status === 409) {
        emit('changed');
      }
      throw new Error('Не удалось сохранить метки. Обновите результаты и повторите.');
    }
    saved.value = { ...values.value };
    emit('changed');
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось сохранить метки.';
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <form
    class="tag-fields"
    @submit.prevent="save"
  >
    <p>
      Отметьте, чем отличается этот кадр. Метки появятся в сводке качества и помогут подобрать
      разнообразный набор.
    </p>
    <div>
      <label
        v-for="(label, key) in coverageFields"
        :key="key"
        >{{ label
        }}<input
          v-model.trim="values[key]"
          maxlength="64"
          :disabled="busy"
      /></label>
    </div>
    <p
      v-if="conflict && changed"
      role="alert"
    >
      Сохранённые метки изменились.
      <button
        class="secondary"
        type="button"
        @click="reset"
      >
        Загрузить сохранённые
      </button>
    </p>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <button
      class="primary"
      :disabled="busy || !changed || conflict"
    >
      {{ busy ? 'Сохраняем…' : 'Сохранить метки' }}
    </button>
  </form>
</template>
<style scoped>
.tag-fields {
  display: grid;
  gap: 12px;
}
p {
  margin: 0;
  color: var(--muted);
  font-size: 0.84rem;
  line-height: 1.45;
}
.tag-fields > div {
  display: grid;
  gap: 9px;
  grid-template-columns: repeat(auto-fit, minmax(min(150px, 100%), 1fr));
}
label {
  display: grid;
  gap: 4px;
  font-size: 0.82rem;
  font-weight: 600;
}
input {
  width: 100%;
  min-width: 0;
}
button {
  justify-self: start;
}
</style>
