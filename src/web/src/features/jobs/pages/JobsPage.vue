<script setup lang="ts">
import { ChevronLeft, ChevronRight, ListChecks, Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import PageHeading from '../../../shared/ui/PageHeading.vue';
import JobRow from '../components/JobRow.vue';
import { hasErrors, jobTitle } from '../jobPresentation';
import { ended, useJobFeed } from '../stores/jobFeed';

const feed = useJobFeed();
const tabs = [
  { key: 'all', label: 'Все', empty: 'Пока нет задач' },
  { key: 'active', label: 'Активные', empty: 'Сейчас нет активных задач' },
  { key: 'errors', label: 'С ошибками', empty: 'Задач с ошибками нет' },
  { key: 'finished', label: 'Завершённые', empty: 'Пока нет завершённых задач' },
] as const;
const selected = ref<(typeof tabs)[number]['key']>('all');
const query = ref('');
const page = ref(1);
const pageSize = 10;
const expanded = ref<string | null>(null);
const matches = computed(() => {
  const term = query.value.trim().toLocaleLowerCase('ru');
  if (!term) {
    return feed.jobs;
  }
  return feed.jobs.filter((job) =>
    [jobTitle(job), job.file_name, job.collection_name].some((text) =>
      text?.toLocaleLowerCase('ru').includes(term),
    ),
  );
});
const groups = computed(() => ({
  all: matches.value,
  active: matches.value.filter((job) => !ended(job.status)),
  errors: matches.value.filter(hasErrors),
  finished: matches.value.filter((job) => ended(job.status)),
}));
const list = computed(() =>
  [...groups.value[selected.value]].sort(
    (a, b) =>
      Number(ended(a.status)) - Number(ended(b.status)) ||
      b.updated_at.localeCompare(a.updated_at) ||
      b.id.localeCompare(a.id),
  ),
);
const pages = computed(() => Math.max(1, Math.ceil(list.value.length / pageSize)));
const start = computed(() => (page.value - 1) * pageSize);
const visible = computed(() => list.value.slice(start.value, start.value + pageSize));
const emptyTitle = computed(() =>
  query.value.trim()
    ? 'Ничего не найдено'
    : (tabs.find((tab) => tab.key === selected.value)?.empty ?? 'Пока нет задач'),
);
watch([query, selected], () => {
  page.value = 1;
  expanded.value = null;
});
watch(pages, (n) => {
  page.value = Math.min(page.value, n);
});
watch(page, () => {
  expanded.value = null;
});
</script>
<template>
  <PageHeading
    title="Центр задач"
    description="Активные задачи и последние запуски по всем коллекциям."
  />
  <section
    class="job-list"
    aria-label="Журнал задач"
  >
    <div class="job-toolbar">
      <div
        class="job-filters"
        role="group"
        aria-label="Состояние задач"
      >
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          :aria-pressed="selected === tab.key"
          @click="selected = tab.key"
        >
          {{ tab.label }} <span v-if="feed.loaded">{{ groups[tab.key].length }}</span>
        </button>
      </div>
      <label class="job-search">
        <Search
          :size="16"
          aria-hidden="true"
        />
        <input
          v-model="query"
          type="search"
          aria-label="Поиск по задаче, файлу или коллекции"
          placeholder="Задача, файл или коллекция"
        />
      </label>
    </div>
    <div
      v-if="feed.error"
      class="load-error"
      role="alert"
    >
      {{ feed.error }}
      <button
        type="button"
        class="secondary"
        @click="feed.reload()"
      >
        Повторить загрузку
      </button>
    </div>
    <p
      v-if="!feed.loaded && !feed.error"
      class="loading"
      role="status"
    >
      Загрузка задач…
    </p>
    <EmptyState
      v-else-if="feed.loaded && !list.length"
      :icon="query.trim() ? Search : ListChecks"
      :title="emptyTitle"
      :description="
        query.trim()
          ? 'Попробуйте другое название или очистите поиск.'
          : selected === 'all'
            ? 'Здесь появятся задачи после запуска обработки.'
            : undefined
      "
    >
      <button
        v-if="query.trim()"
        class="secondary"
        type="button"
        @click="query = ''"
      >
        Очистить поиск
      </button>
    </EmptyState>
    <template v-if="visible.length">
      <div class="job-table">
        <div
          class="column-labels"
          aria-hidden="true"
        >
          <span>Задача</span><span class="collection-label">Коллекция</span><span>Состояние</span
          ><span>Обновлено</span>
        </div>
        <JobRow
          v-for="job in visible"
          :key="job.id"
          :job="job"
          :expanded="expanded === job.id"
          @toggle="expanded = expanded === job.id ? null : job.id"
        />
      </div>
      <nav
        v-if="pages > 1"
        class="pagination"
        aria-label="Страницы журнала"
      >
        <span>{{ start + 1 }}–{{ start + visible.length }} из {{ list.length }}</span>
        <div>
          <button
            type="button"
            class="secondary"
            aria-label="Предыдущая страница"
            :disabled="page === 1"
            @click="page--"
          >
            <ChevronLeft :size="16" />
          </button>
          <span aria-live="polite">{{ page }} / {{ pages }}</span>
          <button
            type="button"
            class="secondary"
            aria-label="Следующая страница"
            :disabled="page === pages"
            @click="page++"
          >
            <ChevronRight :size="16" />
          </button>
        </div>
      </nav>
    </template>
  </section>
</template>
<style scoped>
.job-list {
  container: job-list / inline-size;
  border: 1px solid var(--line);
  background: white;
  border-radius: 12px;
  overflow: clip;
}
.job-toolbar,
.pagination,
.pagination div,
.job-filters,
.job-filters button,
.job-search,
.load-error {
  display: flex;
  align-items: center;
}
.job-toolbar {
  justify-content: space-between;
  gap: 10px 14px;
  padding: 12px 15px;
  flex-wrap: wrap;
}
.job-filters {
  flex-wrap: wrap;
  gap: 3px;
}
.job-filters button {
  gap: 5px;
  border-radius: 7px;
  color: var(--muted);
  font-size: 0.85rem;
  font-weight: 580;
  min-height: 34px;
  padding: 5px 9px;
}
.job-filters button:hover {
  background: #f7f5f9;
}
.job-filters button[aria-pressed='true'] {
  color: #5d398b;
  background: #efe7f8;
}
.job-filters button span {
  font-size: 0.73rem;
  font-variant-numeric: tabular-nums;
  opacity: 0.85;
}
.job-search {
  gap: 7px;
  padding: 0 9px;
  border: 1px solid var(--line);
  border-radius: 7px;
  min-width: 0;
  color: var(--muted);
}
.job-search:focus-within {
  outline: 2px solid var(--violet);
  outline-offset: 1px;
}
.job-search input {
  width: 207px;
  min-width: 0;
  height: 33px;
  font-size: 0.83rem;
  background: transparent;
  padding: 0;
  outline: 0;
  border: none;
}
.job-table {
  --job-columns: minmax(160px, 1.65fr) minmax(95px, 1fr) minmax(130px, 0.7fr) 145px 16px;
}
.column-labels {
  display: grid;
  grid-template-columns: var(--job-columns);
  gap: 14px;
  padding: 8px 16px;
  background: #f8f7fa;
  border-top: 1px solid var(--line);
  color: var(--muted);
  font-size: 0.75rem;
  font-weight: 600;
}
.pagination {
  border-top: 1px solid var(--line);
  justify-content: space-between;
  color: var(--muted);
  font-size: 0.79rem;
  padding: 8px 15px;
  font-variant-numeric: tabular-nums;
}
.pagination div {
  gap: 10px;
}
.pagination button {
  padding: 0;
  width: 32px;
  min-height: 30px;
  justify-content: center;
}
.loading,
.load-error {
  margin: 10px 15px;
}
.load-error {
  gap: 10px;
  flex-wrap: wrap;
}
@container job-list (max-width: 750px) {
  .job-table {
    --job-columns: minmax(0, 1fr) 140px 145px 16px;
  }
  .collection-label {
    display: none;
  }
}
@container job-list (max-width: 540px) {
  .job-toolbar {
    padding: 8px;
    gap: 7px;
  }
  .job-filters {
    width: 100%;
  }
  .job-filters button {
    padding-inline: 5px;
    gap: 3px;
    font-size: 0.78rem;
  }
  .job-search,
  .job-search input {
    flex: 1;
  }
  .job-table {
    --job-columns: minmax(0, 1fr) minmax(95px, 118px) 13px;
  }
  .column-labels {
    display: none;
  }
}
@container job-list (max-width: 380px) {
  .job-filters {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
  }
  .job-filters button {
    justify-content: space-between;
    padding-inline: 8px;
  }
}
</style>
