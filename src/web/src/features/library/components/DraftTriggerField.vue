<script setup lang="ts">
import { Check, Tag } from 'lucide-vue-next';
import { computed, ref, useId, useTemplateRef, watch } from 'vue';
import { apiData, ApiResponseError } from '../../../shared/api/apiData';

const props = defineProps<{
  draft: string;
  trigger: string | null;
  version: number;
  disabled: boolean;
  reload: () => Promise<void>;
}>();
const emit = defineEmits<{
  saved: [value: { id: string; trigger: string | null; version: number }];
  dirty: [value: boolean];
}>();
const input = useTemplateRef('input');
const id = useId();
const value = ref(props.trigger ?? '');
const expected = ref(props.version);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const changed = computed(() => value.value.trim() !== (props.trigger ?? ''));
watch([changed, busy], () => emit('dirty', changed.value || busy.value), { flush: 'sync' });
watch(
  () => [props.version, props.trigger] as const,
  ([version, word], [, oldWord]) => {
    if (value.value.trim() === (oldWord ?? '') || value.value.trim() === (word ?? '')) {
      value.value = word ?? '';
      expected.value = version;
    } else if (oldWord === word) {
      expected.value = version;
    }
  },
);
function reset() {
  value.value = props.trigger ?? '';
  expected.value = props.version;
  error.value = '';
  notice.value = '';
}
async function save() {
  if (!changed.value || busy.value || props.disabled) {
    return;
  }
  const word = value.value.trim();
  error.value = '';
  notice.value = '';
  if (word && !/^[\p{L}\p{N}_-]{1,80}$/u.test(word)) {
    error.value =
      'Введите одно слово длиной до 80 символов. Можно использовать буквы, цифры, дефис и подчёркивание.';
    input.value?.focus();
    return;
  }
  busy.value = true;
  try {
    const saved = await apiData<{ id: string; trigger: string | null; version: number }>(
      'drafts/' + props.draft + '/trigger',
      'PATCH',
      { expected_version: expected.value, trigger: word || null },
    );
    emit('saved', saved);
    notice.value = saved.trigger ? 'Триггерное слово сохранено' : 'Триггерное слово убрано';
  } catch (e) {
    if (e instanceof ApiResponseError && e.status === 409) {
      await props.reload();
      expected.value = props.version;
      error.value = props.trigger
        ? 'Набор изменился. Сейчас сохранено «' +
          props.trigger +
          '». Проверьте слово перед сохранением.'
        : 'Набор изменился. Сейчас общее слово не задано. Проверьте слово перед сохранением.';
    } else {
      error.value = e instanceof Error ? e.message : 'Не удалось сохранить триггерное слово.';
    }
  } finally {
    busy.value = false;
  }
}
defineExpose({ focus: () => input.value?.focus() });
</script>
<template>
  <form
    class="trigger-field"
    @submit.prevent="save"
  >
    <label :for="id"
      ><Tag
        :size="17"
        aria-hidden="true"
      />Триггерное слово</label
    >
    <p :id="id + '-help'">
      При экспорте слово добавится в начало описания каждого включённого кадра. Если оно уже есть в
      тексте, студия пропустит вставку.
    </p>
    <div class="controls">
      <input
        ref="input"
        :id="id"
        v-model="value"
        :aria-describedby="id + '-help'"
        maxlength="80"
        autocomplete="off"
        spellcheck="false"
        placeholder="Например, lexa_person"
        :disabled="disabled || busy"
        @input="
          notice = '';
          error = '';
        "
      />
      <button
        type="submit"
        class="primary"
        :disabled="disabled || busy || !changed"
      >
        {{ busy ? 'Сохраняем…' : 'Сохранить слово' }}
      </button>
      <button
        v-if="changed"
        type="button"
        class="secondary"
        :disabled="busy"
        @click="reset"
      >
        Отмена
      </button>
    </div>
    <p
      v-if="notice"
      class="success"
      role="status"
    >
      <Check
        :size="15"
        aria-hidden="true"
      />{{ notice }}
    </p>
    <p
      v-if="error"
      class="error"
      role="alert"
    >
      {{ error }}
    </p>
  </form>
</template>
<style scoped>
.trigger-field {
  display: grid;
  gap: 8px;
  margin-bottom: 22px;
  padding: 14px 16px;
  background: #f9f6fc;
  border: 1px solid var(--line);
  border-radius: 12px;
}
label,
.controls,
.success {
  display: flex;
  align-items: center;
  gap: 8px;
}
label {
  font-weight: 650;
}
label svg {
  color: var(--accent);
}
p {
  margin: 0;
  max-width: 70ch;
  color: var(--muted);
  font-size: 0.87rem;
}
.controls {
  flex-wrap: wrap;
}
input {
  width: min(100%, 19rem);
  min-width: 0;
}
.success {
  color: #286347;
}
.error {
  color: #933d43;
}
</style>
