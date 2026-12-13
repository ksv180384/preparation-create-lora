<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue';
import { Check, ChevronLeft, ChevronRight, FileText } from 'lucide-vue-next';
import type { CaptionBatch, CaptionEntry, Replacement } from '../api/captionBatches';
import CaptionComparison from './CaptionComparison.vue';

const props = defineProps<{
  batch: CaptionBatch;
  terms?: Replacement;
  busy: boolean;
  applying: boolean;
}>();
const emit = defineEmits<{ apply: [] }>();
const stage = computed(
  () =>
    ({
      preview: { state: 'ready', title: 'Предпросмотр замены', group: 'К замене' },
      applied: { state: 'applied', title: 'Результат замены', group: 'Изменены' },
      undone: { state: 'undone', title: 'Результат отмены', group: 'Восстановлены' },
    })[props.batch.state],
);
const affected = computed(() =>
  props.batch.entries.filter((entry) => entry.state === stage.value.state),
);
const skipped = computed(() =>
  props.batch.entries.filter((entry) => entry.state !== stage.value.state),
);
const group = ref<'affected' | 'skipped'>(affected.value.length ? 'affected' : 'skipped');
const entries = computed(() => (group.value === 'affected' ? affected.value : skipped.value));
const page = ref(0);
const pageSize = 6;
const pageCount = computed(() => Math.ceil(entries.value.length / pageSize));
const offset = computed(() => page.value * pageSize);
const heading = useTemplateRef('heading');
function focusResults() {
  if (heading.value?.getClientRects().length) {
    heading.value.focus({ preventScroll: true });
    heading.value.scrollIntoView({ block: 'nearest' });
  }
}
onMounted(focusResults);
async function changePage(step: number) {
  page.value += step;
  await nextTick();
  focusResults();
}
function selectGroup(value: 'affected' | 'skipped') {
  group.value = value;
  page.value = 0;
}
function reason(entry: CaptionEntry) {
  switch (entry.state) {
    case 'no_match':
      return entry.before ? 'Искомый текст не найден.' : 'У исходника пока нет текста подписи.';
    case 'locked':
      return 'Подпись защищена. Для замены включите поиск по заблокированным подписям.';
    case 'too_long':
      return 'После замены подпись превысила бы лимит в 65 535 символов.';
    case 'conflict':
      return 'Кадр изменился после предпросмотра. Повторите поиск по актуальным подписям.';
    case 'undo_conflict':
      return 'Кадр изменился после замены. Более поздние правки сохранены.';
  }
}
</script>
<template>
  <section
    class="results"
    aria-labelledby="caption-results-title"
  >
    <header class="results-heading">
      <div>
        <h3
          ref="heading"
          id="caption-results-title"
          tabindex="-1"
        >
          {{ stage.title }}
        </h3>
        <p role="status">
          Проверено исходников: {{ batch.entries.length }}.
          <template v-if="batch.entries.length && !skipped.length"
            >{{ stage.group }}: {{ affected.length }}.</template
          >
          <template v-else-if="skipped.length && !affected.length">Все кадры пропущены.</template>
        </p>
      </div>
      <button
        v-if="batch.state === 'preview' && affected.length"
        type="button"
        class="primary"
        :disabled="busy"
        @click="emit('apply')"
      >
        <Check
          :size="16"
          aria-hidden="true"
        />{{ applying ? 'Сохраняем…' : 'Применить замену' }}
      </button>
    </header>
    <p
      v-if="!batch.entries.length"
      class="notice"
    >
      В этой выборке нет исходников. Проверьте выбор кадров в галерее.
    </p>
    <template v-else>
      <div
        v-if="affected.length && skipped.length"
        class="segmented"
        role="group"
        aria-label="Какие кадры показать"
      >
        <button
          type="button"
          :aria-pressed="group === 'affected'"
          @click="selectGroup('affected')"
        >
          {{ stage.group }} · {{ affected.length }}
        </button>
        <button
          type="button"
          :aria-pressed="group === 'skipped'"
          @click="selectGroup('skipped')"
        >
          Пропущены · {{ skipped.length }}
        </button>
      </div>
      <ul
        class="entries"
        :aria-label="group === 'affected' ? stage.group : 'Пропущенные кадры'"
      >
        <li
          v-for="entry in entries.slice(offset, offset + pageSize)"
          :key="entry.id"
        >
          <h4>
            <FileText
              :size="16"
              aria-hidden="true"
            />{{ entry.name }}
          </h4>
          <CaptionComparison
            v-if="group === 'affected'"
            :entry="entry"
            :terms="terms"
          />
          <p
            v-else
            class="reason"
          >
            {{ reason(entry) }}
          </p>
        </li>
      </ul>
      <nav
        v-if="pageCount > 1"
        aria-label="Страницы результатов"
      >
        <button
          type="button"
          class="secondary"
          aria-label="Предыдущая страница"
          :disabled="page === 0"
          @click="changePage(-1)"
        >
          <ChevronLeft :size="16" />
        </button>
        <span aria-live="polite"
          >{{ offset + 1 }}–{{ Math.min(offset + pageSize, entries.length) }} из
          {{ entries.length }}</span
        >
        <button
          type="button"
          class="secondary"
          aria-label="Следующая страница"
          :disabled="page + 1 === pageCount"
          @click="changePage(1)"
        >
          <ChevronRight :size="16" />
        </button>
      </nav>
    </template>
  </section>
</template>
<style scoped>
.results {
  margin-top: 20px;
  padding-top: 20px;
  border-top: 1px solid var(--line);
}
.results-heading,
nav {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 18px;
}
h3,
h4,
p {
  margin: 0;
}
h3 {
  font-size: 1.05rem;
  scroll-margin-block: 4rem;
}
.results-heading p,
.reason,
.notice {
  margin-top: 5px;
  font-size: 0.88rem;
  line-height: 1.5;
  color: var(--muted);
}
.segmented {
  margin-top: 12px;
  width: fit-content;
}
.entries {
  list-style: none;
  padding: 0;
  margin: 12px 0 0;
  display: grid;
  gap: 10px;
}
li {
  min-width: 0;
  border: 1px solid var(--line);
  border-radius: 10px;
  overflow: hidden;
  background: #faf8fc;
}
h4 {
  display: flex;
  gap: 8px;
  align-items: center;
  padding: 9px 14px;
  font-size: 0.88rem;
  overflow-wrap: anywhere;
}
h4 svg {
  color: #806b90;
  flex: none;
}
.reason {
  padding: 0 14px 11px;
  margin: 0;
}
nav {
  justify-content: center;
  margin-top: 12px;
  font-size: 0.86rem;
  font-variant-numeric: tabular-nums;
  color: var(--muted);
}
nav button {
  padding: 6px 9px;
}
</style>
