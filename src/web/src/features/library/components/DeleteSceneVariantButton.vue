<script setup lang="ts">
import { ref, useId, useTemplateRef } from 'vue';
import { Trash2 } from 'lucide-vue-next';
import { apiData } from '../../../shared/api/apiData';
import AppTooltip from '../../../shared/ui/AppTooltip.vue';

const props = defineProps<{
  asset: string;
  variant: string;
  position: number;
  saved: boolean;
  disabled: boolean;
}>();
const emit = defineEmits<{ removed: [id: string] }>();
const dialog = useTemplateRef('dialog');
const trigger = useTemplateRef('trigger');
const titleId = useId();
const hintId = useId();
const busy = ref(false);
const error = ref('');

async function remove() {
  if (busy.value) {
    return;
  }
  const id = props.variant;
  busy.value = true;
  error.value = '';
  try {
    await apiData(`images/${props.asset}/scene-removal/${id}`, 'DELETE');
    dialog.value?.close();
    emit('removed', id);
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось удалить вариант.';
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <button
    ref="trigger"
    class="trash"
    type="button"
    aria-label="Удалить вариант"
    aria-haspopup="dialog"
    :aria-describedby="hintId"
    :disabled="disabled"
    @click="
      error = '';
      dialog?.showModal();
    "
  >
    <Trash2
      :size="17"
      aria-hidden="true"
    />
    <AppTooltip
      :id="hintId"
      :anchor="trigger"
      title="Удалить вариант"
      description="Убрать этот результат из истории маски и освободить место."
    />
  </button>
  <dialog
    ref="dialog"
    :aria-labelledby="titleId"
    @keydown.stop
    @cancel.stop="busy && $event.preventDefault()"
  >
    <h3 :id="titleId">Удалить вариант {{ position }}?</h3>
    <p>
      Этот результат исчезнет из истории маски без возможности восстановления.<template
        v-if="saved"
      >
        Сохранённая копия останется в коллекции.</template
      >
    </p>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <footer>
      <button
        type="button"
        class="secondary"
        :disabled="busy"
        autofocus
        @click="dialog?.close()"
      >
        Оставить
      </button>
      <button
        type="button"
        class="confirm"
        :disabled="busy"
        @click="remove"
      >
        {{ busy ? 'Удаляем…' : 'Удалить вариант' }}
      </button>
    </footer>
  </dialog>
</template>
<style scoped>
.trash {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: 1px solid var(--line);
  border-radius: 7px;
  color: #96384a;
  background: white;
}
.trash:enabled:hover {
  background: #fff1f3;
  border-color: #d397a1;
}
dialog {
  width: min(380px, calc(100% - 32px));
  margin: auto;
  padding: 20px;
  border: 1px solid var(--line);
  border-radius: 14px;
  color: var(--ink);
  background: white;
  box-shadow: 0 16px 60px #241c3740;
}
dialog::backdrop {
  background: #211b2ab0;
}
h3 {
  margin: 0;
  font-size: 1.04rem;
}
p {
  margin: 10px 0 16px;
  color: var(--muted);
}
p[role='alert'] {
  color: #96384a;
}
footer {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
.confirm {
  border-radius: 7px;
  padding: 7px 12px;
  color: white;
  background: #9c3449;
}
</style>
