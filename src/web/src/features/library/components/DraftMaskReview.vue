<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { ShieldCheck, ChevronDown } from 'lucide-vue-next';
import FrameMaskOverlay from './FrameMaskOverlay.vue';
import { apiData, ApiResponseError } from '../../../shared/api/apiData';
import type { MaskReview } from '../api/draftFrameOptions';

const props = defineProps<{
  asset: string;
  name: string;
  review: MaskReview;
  busy: boolean;
  refresh: () => Promise<void>;
}>();
const emit = defineEmits<{ working: [busy: boolean]; confirmed: [] }>();
const open = ref(false);
const panel = useId();
const imageReady = ref(false);
const maskReady = ref(false);
const retry = ref(0);
const error = ref('');
const refreshNeeded = ref(false);
const saved = ref(false);
const saving = ref(false);
const ready = computed(
  () => imageReady.value && maskReady.value && !refreshNeeded.value && !saved.value,
);
onBeforeUnmount(() => {
  if (saving.value) {
    emit('working', false);
  }
});

function toggle() {
  open.value = !open.value;
  imageReady.value = false;
  maskReady.value = false;
}

function previewFailed() {
  refreshNeeded.value = true;
  error.value = 'Не удалось показать актуальное изображение с маской.';
}
async function submit(confirm: boolean) {
  if (props.busy || saving.value || (confirm && !ready.value)) {
    return;
  }
  saving.value = true;
  emit('working', true);
  error.value = '';
  try {
    if (confirm) {
      await apiData('images/' + props.asset + '/protection/confirm', 'POST', {
        revision: props.review.revision,
        normalized: props.review.normalized,
      });
      saved.value = true;
      emit('confirmed');
    }
    await props.refresh();
    if (!saved.value) {
      imageReady.value = false;
      maskReady.value = false;
      refreshNeeded.value = false;
      retry.value++;
    }
  } catch (e) {
    refreshNeeded.value ||= saved.value || (e instanceof ApiResponseError && e.status === 409);
    error.value = e instanceof Error ? e.message : 'Не удалось обновить маску.';
  } finally {
    saving.value = false;
    emit('working', false);
  }
}
</script>
<template>
  <div class="mask-review">
    <button
      class="toggle"
      type="button"
      :disabled="busy"
      :aria-expanded="open"
      :aria-controls="panel"
      @click="toggle"
    >
      <ShieldCheck :size="17" />Проверить маску<ChevronDown
        :size="15"
        :class="{ up: open }"
      />
    </button>
    <div
      v-if="open"
      :id="panel"
      class="review-body"
    >
      <p>Проверьте, что цветом выделен весь персонаж, включая волосы, руки и ноги.</p>
      <svg
        :key="retry"
        class="preview"
        :viewBox="'0 0 ' + review.source.join(' ')"
        role="img"
        :aria-label="'Маска персонажа · ' + name"
      >
        <image
          :href="'/api/media/' + review.normalized"
          :width="review.source[0]"
          :height="review.source[1]"
          @load="imageReady = true"
          @error="previewFailed"
        />
        <FrameMaskOverlay
          :asset="asset"
          :revision="review.revision"
          :source="review.source"
          color="#bd89ff"
          @load="maskReady = true"
          @error="previewFailed"
        />
      </svg>
      <p
        v-if="saved && error"
        role="status"
      >
        Маска подтверждена. Обновите варианты кадра.
      </p>
      <p
        v-if="error"
        role="alert"
      >
        {{ error }}
      </p>
      <div class="actions">
        <button
          v-if="refreshNeeded || saved"
          type="button"
          class="secondary"
          :disabled="busy"
          @click="submit(false)"
        >
          Обновить просмотр
        </button>
        <button
          v-else
          type="button"
          class="primary"
          :disabled="busy || !ready"
          @click="submit(true)"
        >
          {{ saving ? 'Подтверждаем…' : 'Подтвердить маску' }}
        </button>
        <RouterLink
          :to="{ name: 'viewer', params: { asset }, hash: '#mask' }"
          target="_blank"
          rel="noopener"
          >Исправить в рабочем окне</RouterLink
        >
        <button
          v-if="!refreshNeeded && !saved"
          type="button"
          class="text-btn"
          :disabled="busy"
          @click="submit(false)"
        >
          Обновить
        </button>
      </div>
    </div>
  </div>
</template>
<style scoped>
.mask-review {
  margin: 0 12px 10px;
}
.toggle,
.actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 7px;
}
.toggle {
  background: #f2ecf8;
  color: #624283;
  border-radius: 7px;
  padding: 6px 9px;
  font-size: 0.83rem;
  font-weight: 600;
}
.up {
  transform: rotate(180deg);
}
.review-body {
  display: grid;
  gap: 9px;
  margin-top: 9px;
}
.review-body p,
.actions {
  font-size: 0.84rem;
  margin: 0;
}
.preview {
  display: block;
  width: 100%;
  height: clamp(180px, 42vh, 360px);
  background: #302d34;
  border-radius: 8px;
}
.actions {
  gap: 8px 14px;
}
.actions a {
  color: #684488;
}
[role='alert'] {
  color: #943b4b;
}
</style>
