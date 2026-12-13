<script setup lang="ts">
import { Check, Download, ShieldAlert, ShieldCheck, X } from 'lucide-vue-next';

defineProps<{
  artifact: string | null;
  qa?: { integrity_passed: boolean; signals: string[] };
  reviewable: boolean;
  busy: boolean;
  compact?: boolean;
}>();
const emit = defineEmits<{ review: [decision: 'accept' | 'reject'] }>();
</script>
<template>
  <section
    class="result"
    :class="{ compact }"
    aria-label="Результат дорисовки"
  >
    <template v-if="qa && artifact">
      <img
        :src="'/api/media/' + artifact"
        alt="Результат расширения для проверки"
      />
      <div
        class="quality"
        :class="{ warning: !qa.integrity_passed }"
      >
        <component
          :is="qa.integrity_passed ? ShieldCheck : ShieldAlert"
          :size="16"
          aria-hidden="true"
        />
        <div>
          <strong>{{
            qa.integrity_passed
              ? 'Исходные пиксели и маска сохранены'
              : 'Целостность нарушена. Принятие заблокировано.'
          }}</strong>
          <span v-if="qa.signals.includes('PERSON_OR_BODY_IN_NEW_AREA')"
            >Детектор отметил человека в новой области.</span
          >
          <span v-else-if="reviewable">Проверьте границы силуэта, руки и фон.</span>
        </div>
      </div>
    </template>
    <div class="result-actions">
      <button
        v-if="reviewable && qa"
        class="primary"
        :disabled="busy || !qa.integrity_passed"
        @click="emit('review', 'accept')"
      >
        <Check
          :size="14"
          aria-hidden="true"
        />Принять для набора
      </button>
      <slot />
      <button
        v-if="reviewable && qa"
        class="secondary"
        :disabled="busy"
        @click="emit('review', 'reject')"
      >
        <X
          :size="14"
          aria-hidden="true"
        />Отклонить
      </button>
      <a
        v-if="artifact"
        :href="'/api/media/' + artifact"
        download
        aria-label="Скачать результат в PNG"
        title="Скачать результат в PNG"
      >
        <Download
          :size="15"
          aria-hidden="true"
        />PNG
      </a>
    </div>
  </section>
</template>
<style scoped>
.result {
  display: grid;
  gap: 9px;
  min-width: 0;
}
.result img {
  display: block;
  max-width: 100%;
  max-height: 28rem;
  object-fit: contain;
}
.compact img {
  width: 100%;
  max-height: min(39dvh, 300px);
  background: #312e37;
  border-radius: 10px;
}
.quality {
  display: flex;
  gap: 7px;
  align-items: flex-start;
  font-size: 0.79rem;
  line-height: 1.4;
}
.compact .quality {
  padding: 3px 1px;
  align-items: flex-start;
}
.compact .quality strong {
  color: var(--ink);
}
.quality svg {
  flex: none;
  margin-top: 1px;
  color: #3a7b61;
}
.quality.warning svg {
  color: #a24933;
}
.quality strong,
.quality span {
  display: block;
}
.quality strong {
  font-weight: 580;
}
.quality span {
  color: var(--muted);
}
.result-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px;
}
.result-actions :is(a, button) {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-height: 32px;
  border-radius: 7px;
  padding: 4px 8px;
  font-size: 0.79rem;
}
.result-actions a {
  margin-inline-start: auto;
  color: #654789;
  text-decoration: none;
}
.result-actions a:hover,
.result-actions a:focus-visible {
  background: var(--pale);
}
</style>
