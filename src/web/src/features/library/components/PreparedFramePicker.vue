<script setup lang="ts">
import { ref, useId, useTemplateRef } from 'vue';
import { Check, Images, X } from 'lucide-vue-next';
import { apiData } from '../../../shared/api/apiData';
import { notify } from '../../../shared/ui/toasts';
import MaskOptionButton from './MaskOptionButton.vue';
import { useMaskCropTools } from './maskCropTools';
import type { FrameCrop } from './cropFrame';

type PreparedFrame = FrameCrop & {
  artifact: string;
  name: string | null;
  kind: string;
  created_at: string;
};
const props = defineProps<{ asset: string; compact?: boolean; disabled?: boolean }>();
const { crop, restoreCrop, fixedTarget } = useMaskCropTools();
const dialog = useTemplateRef('dialog');
const title = useId();
const frames = ref<PreparedFrame[]>([]);
const loading = ref(false);
const error = ref('');
const date = new Intl.DateTimeFormat('ru', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
});
async function open() {
  dialog.value?.showModal();
  if (loading.value) {
    return;
  }
  loading.value = true;
  error.value = '';
  try {
    const data = await apiData<PreparedFrame[]>('images/' + props.asset + '/prepared-frames');
    const source = crop.value?.source;
    const seen = new Set<string>();
    frames.value = data.filter((frame) => {
      if (!source || !frame.source.every((n, i) => n === source[i])) {
        return false;
      }
      const key = [...frame.rect, ...frame.target].join(',');
      if (seen.has(key)) {
        return false;
      }
      seen.add(key);
      return true;
    });
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось загрузить готовые кадры.';
  } finally {
    loading.value = false;
  }
}
function matches(frame: PreparedFrame) {
  return (
    crop.value &&
    frame.rect.every((n, i) => n === crop.value!.rect[i]) &&
    frame.target.every((n, i) => n === crop.value!.target[i])
  );
}
function choose(frame: PreparedFrame) {
  restoreCrop(frame);
  dialog.value?.close();
  notify('Рамка восстановлена по готовому кадру.', 'success');
}
</script>
<template>
  <MaskOptionButton
    v-if="compact"
    :icon="Images"
    label="Рамка из готового кадра"
    hint="Выберите результат обрезки или дорисовки, чтобы вернуть его рамку и размер холста."
    :unavailable="disabled"
    aria-haspopup="dialog"
    @click="open"
  />
  <button
    v-else
    type="button"
    class="secondary picker-button"
    :disabled="disabled"
    aria-haspopup="dialog"
    @click="open"
  >
    <Images :size="16" />Рамка из готового кадра
  </button>
  <dialog
    ref="dialog"
    class="prepared-frames"
    :aria-labelledby="title"
    @keydown.stop
  >
    <header>
      <h2 :id="title">Рамка из готового кадра</h2>
      <button
        class="close"
        type="button"
        aria-label="Закрыть"
        @click="dialog?.close()"
      >
        <X :size="18" />
      </button>
    </header>
    <p
      v-if="loading"
      role="status"
    >
      Загружаем готовые кадры…
    </p>
    <div
      v-else-if="error"
      role="alert"
    >
      <p>{{ error }}</p>
      <button
        class="secondary"
        type="button"
        @click="open"
      >
        Повторить загрузку
      </button>
    </div>
    <p v-else-if="!frames.length">
      Для этого исходника пока нет готовых кадров с сохранённой рамкой.
    </p>
    <template v-else>
      <p>
        {{
          fixedTarget
            ? 'Выберите композицию. Рамка будет подогнана под разрешение коллекции.'
            : 'Выберите изображение, чтобы восстановить положение рамки и размер холста.'
        }}
      </p>
      <ul>
        <li
          v-for="frame in frames"
          :key="frame.artifact"
        >
          <button
            type="button"
            class="frame-option"
            @click="choose(frame)"
          >
            <img
              :src="'/api/media/' + frame.artifact"
              loading="lazy"
              alt=""
            />
            <span class="details"
              ><strong>{{ frame.name || 'Готовый кадр' }}</strong
              ><span
                >{{ frame.target.join(' × ') }} пикс. ·
                {{ frame.kind === 'canvas' ? 'Дорисовка' : 'Обрезка' }}</span
              ><small
                >Рамка {{ frame.rect.slice(2).join(' × ') }} ·
                {{ date.format(new Date(frame.created_at)) }}</small
              ></span
            >
            <Check
              v-if="matches(frame)"
              :size="17"
              aria-label="Рамка совпадает"
              role="img"
            />
          </button>
        </li>
      </ul>
    </template>
  </dialog>
</template>
<style scoped>
.picker-button,
.close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  min-height: 34px;
}
.prepared-frames {
  box-sizing: border-box;
  width: min(460px, calc(100vw - 28px));
  max-height: 80dvh;
  overflow: auto;
  padding: 20px;
  border: 1px solid var(--line);
  border-radius: 14px;
  color: var(--ink);
  background: white;
  box-shadow: 0 12px 50px #211a3033;
  text-align: left;
  white-space: normal;
}
.prepared-frames::backdrop {
  background: #20192c80;
}
.prepared-frames header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.prepared-frames h2 {
  margin: 0;
  font-size: 1.13rem;
}
.prepared-frames p {
  margin: 10px 0;
  color: var(--muted);
  font-size: 0.9rem;
}
.prepared-frames ul {
  display: grid;
  gap: 6px;
  list-style: none;
  padding: 0;
  margin: 14px 0 0;
}
.close {
  width: 34px;
  border-radius: 6px;
}
.frame-option {
  width: 100%;
  display: flex;
  gap: 12px;
  align-items: center;
  padding: 7px;
  border: 1px solid var(--line);
  border-radius: 9px;
  text-align: left;
}
.frame-option:hover,
.close:hover {
  background: #f6f2fa;
}
.frame-option:focus-visible,
.close:focus-visible {
  outline: 2px solid var(--violet);
  outline-offset: 1px;
}
.frame-option img {
  width: 68px;
  height: 68px;
  object-fit: contain;
  background: #f2eff4;
  border-radius: 5px;
}
.details {
  display: grid;
  gap: 3px;
  flex: 1;
  min-width: 0;
  font-size: 0.84rem;
}
.details strong {
  overflow-wrap: anywhere;
}
.details small {
  color: var(--muted);
}
</style>
