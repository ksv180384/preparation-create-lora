<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { onUnmounted, ref } from 'vue';
import { apiData, createOnce, errorText } from '../../../shared/api/apiData';
const props = defineProps<{ draft: string; item: string; version: number; dirty: boolean }>();
const emit = defineEmits<{ complete: [] }>();
const language = ref('en'),
  goal = ref('character'),
  trigger = ref(''),
  detail = ref('short'),
  format = ref('sentence');
const busy = ref(false),
  message = ref(''),
  text = ref('');
let timer: ReturnType<typeof setTimeout>;
let closed = false;
onUnmounted(() => {
  closed = true;
  clearTimeout(timer);
});
type Status = {
  status: string;
  gpu_wait_message: string | null;
  error_message: string | null;
  result: { caption: string; disposition: string } | null;
};
async function observe(id: string) {
  if (closed) {
    return;
  }
  try {
    const r = await apiData<Status>('lm-requests/' + id);
    if (r.result) {
      message.value =
        r.result.disposition === 'proposal'
          ? 'Сохранено предложение. Действующая подпись защищена.'
          : 'Подпись создана. Проверьте текст.';
      text.value = r.result.caption;
      busy.value = false;
      emit('complete');
    } else if (['failed', 'skipped', 'cancelled'].includes(r.status)) {
      message.value =
        r.error_message ??
        (r.status === 'cancelled' ? 'Генерация отменена.' : 'Не удалось получить подпись.');
      busy.value = false;
    } else {
      message.value = r.gpu_wait_message ?? 'Ожидаем ответ модели';
      timer = setTimeout(() => observe(id), 1200);
    }
  } catch (e) {
    message.value = errorText(e);
    busy.value = false;
  }
}
async function generate() {
  busy.value = true;
  text.value = '';
  message.value = 'Ожидаем ответ модели';
  try {
    const j = await createOnce<{ id: string }>(
      'drafts/' + props.draft + '/items/' + props.item + '/generate-caption',
      {
        expected_version: props.version,
        language: language.value,
        trigger: trigger.value,
        goal: goal.value,
        detail: detail.value,
        format: format.value,
      },
    );
    await observe(j.id);
  } catch (e) {
    message.value = errorText(e);
    busy.value = false;
  }
}
</script>
<template>
  <section>
    <h3>Описание с LM Studio</h3>
    <form
      class="generation-form"
      @submit.prevent="generate"
    >
      <label
        >Язык<AppSelect v-model="language">
          <option value="en">Английский</option>
          <option value="ru">Русский</option>
        </AppSelect></label
      ><label
        >Цель<AppSelect v-model="goal">
          <option value="character">Персонаж</option>
          <option value="clothing">Одежда</option>
          <option value="style">Стиль</option>
        </AppSelect></label
      ><label
        >Триггер<input
          v-model="trigger"
          maxlength="80" /></label
      ><label
        >Детальность<AppSelect v-model="detail">
          <option value="short">Кратко</option>
          <option value="detailed">Подробно</option>
        </AppSelect></label
      ><label
        >Формат<AppSelect v-model="format">
          <option value="sentence">Предложения</option>
          <option value="tags">Теги</option>
        </AppSelect></label
      ><button
        class="primary"
        :disabled="busy || dirty"
      >
        Сгенерировать подпись
      </button>
    </form>
    <p
      v-if="message"
      role="status"
    >
      {{ message }}
    </p>
    <p v-if="text">{{ text }}</p>
  </section>
</template>
<style scoped>
.generation-form {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(150px, 100%), 1fr));
  gap: 10px 12px;
  align-items: end;
}
.generation-form label {
  display: grid;
  gap: 4px;
  min-width: 0;
  font-size: 0.82rem;
  font-weight: 600;
}
.generation-form :is(input, select) {
  width: 100%;
}
.generation-form button {
  grid-column: 1 / -1;
  justify-self: start;
}
p {
  font-size: 0.86rem;
  overflow-wrap: anywhere;
}
</style>
