<script setup lang="ts">
import { onMounted, onScopeDispose, ref, useId, useTemplateRef } from 'vue';
import { X } from 'lucide-vue-next';
import { apiData } from '../../../shared/api/apiData';
import { notify } from '../../../shared/ui/toasts';

const props = defineProps<{
  assetId: string;
  artifact: string;
  position: number;
  trigger: HTMLButtonElement;
}>();
const emit = defineEmits<{ dismiss: []; deleting: [value: boolean]; removed: [id: string] }>();
const panel = useTemplateRef('panel');
const keep = useTemplateRef('keep');
const titleId = useId();
const descriptionId = useId();
const busy = ref(false);
const error = ref('');

function dismiss() {
  if (!busy.value) {
    emit('dismiss');
    props.trigger.focus({ preventScroll: true });
  }
}
function dismissOutside(event: Event) {
  const target = event.target;
  if (
    !busy.value &&
    target instanceof Node &&
    !panel.value?.contains(target) &&
    !props.trigger.contains(target)
  ) {
    emit('dismiss');
  }
}
function cancel(event: Event) {
  event.preventDefault();
  dismiss();
}
const composer = props.trigger.closest('dialog');
onMounted(() => {
  keep.value?.focus({ preventScroll: true });
  document.addEventListener('pointerdown', dismissOutside, true);
  document.addEventListener('focusin', dismissOutside, true);
  composer?.addEventListener('cancel', cancel);
});
onScopeDispose(() => {
  document.removeEventListener('pointerdown', dismissOutside, true);
  document.removeEventListener('focusin', dismissOutside, true);
  composer?.removeEventListener('cancel', cancel);
});

async function remove() {
  if (busy.value) {
    return;
  }
  busy.value = true;
  emit('deleting', true);
  error.value = '';
  try {
    const data = await apiData<{ retained: boolean }>(
      `images/${props.assetId}/prepared-frames/${props.artifact}`,
      'DELETE',
    );
    emit('removed', props.artifact);
    notify(
      data.retained
        ? 'Вариант удалён из списка. Файл сохранён для существующего набора или задания.'
        : 'Вариант удалён.',
      'success',
    );
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось удалить вариант.';
  } finally {
    busy.value = false;
    emit('deleting', false);
  }
}
</script>
<template>
  <div
    ref="panel"
    class="delete-confirmation"
    role="group"
    :aria-labelledby="titleId"
    :aria-describedby="descriptionId"
    @keydown.esc.stop.prevent="dismiss"
  >
    <strong :id="titleId"
      >Удалить <span class="variant-number">вариант {{ position }}?</span></strong
    >
    <p :id="descriptionId">
      <span
        v-if="error"
        role="alert"
        >{{ error }}</span
      >
      <template v-else>Исходник и наборы сохранятся.</template>
    </p>
    <div class="buttons">
      <button
        ref="keep"
        class="keep"
        type="button"
        aria-label="Оставить"
        title="Оставить"
        :disabled="busy"
        @click="dismiss"
      >
        <span>Оставить</span>
        <X
          :size="15"
          aria-hidden="true"
        />
      </button>
      <button
        class="confirm"
        type="button"
        :aria-disabled="busy"
        @click="remove"
      >
        {{ busy ? 'Удаление…' : 'Удалить' }}
      </button>
    </div>
  </div>
</template>
<style scoped>
.delete-confirmation {
  position: absolute;
  container-type: inline-size;
  inset: 39px 5px auto;
  z-index: 1;
  max-width: 190px;
  max-height: calc(100% - 44px);
  margin-inline-start: auto;
  display: flex;
  flex-direction: column;
  gap: 5px;
  padding: 8px;
  border: 1px solid #dfcdd2;
  border-radius: 8px;
  background: white;
  color: var(--ink);
  box-shadow: 0 3px 12px #30203233;
  overflow: auto;
}
.delete-confirmation strong {
  flex: none;
  font-size: 0.82rem;
  line-height: 1.3;
}
.variant-number {
  white-space: nowrap;
}
p {
  margin: 0;
  min-height: 0;
  overflow: auto;
  overflow-wrap: anywhere;
  color: var(--muted);
  font-size: 0.75rem;
  line-height: 1.35;
}
[role='alert'] {
  color: #962e41;
}
.buttons {
  display: flex;
  flex: none;
  flex-wrap: wrap;
  gap: 4px;
  margin-top: 2px;
}
.buttons button {
  flex: 1;
  min-height: 30px;
  padding: 3px 5px;
  border-radius: 5px;
  font-size: 0.75rem;
  font-weight: 600;
}
.keep {
  color: var(--ink);
  background: #f1eef3;
}
.keep svg {
  display: none;
}
.keep:enabled:hover {
  background: #e8e3eb;
}
.confirm {
  background: #9f3347;
  color: white;
}
.confirm:not([aria-disabled='true']):hover {
  background: #85283a;
}
.confirm[aria-disabled='true'] {
  opacity: 0.7;
  cursor: wait;
}
@container (max-width: 115px) {
  .buttons .keep {
    display: grid;
    place-items: center;
    flex: 0 0 28px;
  }
  .keep svg {
    display: block;
  }
  .keep span {
    display: none;
  }
}
</style>
