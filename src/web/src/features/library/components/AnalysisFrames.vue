<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import {
  BadgeAlert,
  Bookmark,
  ChevronLeft,
  ChevronRight,
  ListFilter,
  Search,
} from 'lucide-vue-next';
import AppSelect from '../../../shared/ui/AppSelect.vue';
import AnalysisThumbnail from './AnalysisThumbnail.vue';
import AnalysisFrameDetail from './AnalysisFrameDetail.vue';
import { frameAttention, type AnalysisFrame } from '../api/collectionAnalysis';
const props = defineProps<{ collection: string; frames: AnalysisFrame[] }>();
const emit = defineEmits<{ refresh: [] }>();
const filters = [
  { id: 'all', label: 'Все кадры', matches: () => true },
  {
    id: 'attention',
    label: 'Требуют внимания',
    matches: (f: AnalysisFrame) => !!frameAttention(f),
  },
  {
    id: 'people',
    label: 'Проверить число персонажей',
    matches: (f: AnalysisFrame) => f.person.decision === 'needs_review',
  },
  {
    id: 'similarity',
    label: 'Сверить с эталоном',
    matches: (f: AnalysisFrame) => !!f.similarity?.suspect && !f.similarity_review,
  },
  { id: 'references', label: 'Эталоны', matches: (f: AnalysisFrame) => f.reference },
  {
    id: 'untagged',
    label: 'Без меток',
    matches: (f: AnalysisFrame) => !Object.keys(f.coverage_tags ?? {}).length,
  },
] as const;
const search = ref('');
const filter = ref<string>('all');
const picked = ref('');
const tool = ref<'people' | 'reference' | 'tags' | ''>('');
const title = useTemplateRef('title');
const counts = computed(() =>
  Object.fromEntries(filters.map((f) => [f.id, props.frames.filter(f.matches).length])),
);
const rows = computed(() => {
  const term = search.value.trim().toLocaleLowerCase('ru');
  const match = filters.find((entry) => entry.id === filter.value) ?? filters[0];
  return props.frames.filter(
    (frame) => match.matches(frame) && frame.name.toLocaleLowerCase('ru').includes(term),
  );
});
const current = computed(
  () => rows.value.find((frame) => frame.id === picked.value) ?? rows.value[0],
);
const index = computed(() => rows.value.findIndex((f) => f.id === current.value?.id));
const perPage = 6;
const page = computed(() => Math.floor(Math.max(index.value, 0) / perPage));
const visible = computed(() => rows.value.slice(page.value * perPage, (page.value + 1) * perPage));
function turn(direction: number) {
  const frame = rows.value[(page.value + direction) * perPage];
  if (frame) {
    picked.value = frame.id;
  }
}
function resetFilter() {
  search.value = '';
  filter.value = 'all';
}
async function reveal(id?: string, tags = false) {
  resetFilter();
  if (id) {
    picked.value = id;
  }
  tool.value = tags ? 'tags' : '';
  await nextTick();
  title.value?.focus({ preventScroll: true });
  title.value?.scrollIntoView({ block: 'nearest' });
}
defineExpose({ reveal });
</script>
<template>
  <section
    class="frame-browser"
    aria-label="Результаты по кадрам"
  >
    <div class="section-heading">
      <div>
        <h3
          ref="title"
          tabindex="-1"
        >
          Результаты по кадрам
        </h3>
        <p>
          Выберите исходник, чтобы посмотреть измерения, проверить персонажей или добавить метки.
        </p>
      </div>
      <button
        v-if="counts.attention"
        type="button"
        class="attention-count"
        :aria-pressed="filter === 'attention'"
        @click="
          search = '';
          filter = filter === 'attention' ? 'all' : 'attention';
        "
      >
        <BadgeAlert
          :size="16"
          aria-hidden="true"
        />Требуют внимания <b>{{ counts.attention }}</b>
      </button>
    </div>
    <div class="frame-grid">
      <div class="frame-list">
        <div class="list-controls">
          <label class="find-frame"
            ><Search
              :size="15"
              aria-hidden="true" /><input
              v-model="search"
              type="search"
              placeholder="Поиск по имени файла"
              aria-label="Поиск по имени файла"
          /></label>
          <label class="filter-frame"
            ><ListFilter
              :size="16"
              aria-hidden="true"
            /><AppSelect
              v-model="filter"
              aria-label="Фильтр кадров"
              ><option
                v-for="entry in filters"
                :key="entry.id"
                :value="entry.id"
              >
                {{ entry.label }} ({{ counts[entry.id] }})
              </option></AppSelect
            ></label
          >
        </div>
        <template v-if="current">
          <div class="desktop-frames">
            <button
              type="button"
              v-for="frame in visible"
              :key="frame.id"
              class="file"
              :aria-pressed="frame.id === current.id"
              @click="picked = frame.id"
            >
              <AnalysisThumbnail :thumbnail="frame.thumbnail" />
              <span
                ><strong>{{ frame.name }}</strong
                ><small
                  v-if="frameAttention(frame)"
                  class="attention-text"
                  >{{ frameAttention(frame) }}</small
                ><small v-else-if="frame.reference"
                  ><Bookmark
                    :size="12"
                    aria-hidden="true"
                  />
                  Эталон</small
                ><small v-else>{{
                  frame.cv_quality
                    ? frame.cv_quality.width + ' × ' + frame.cv_quality.height + ' пикс.'
                    : 'Размер ещё не измерен'
                }}</small></span
              >
            </button>
            <div
              class="pages"
              v-if="rows.length > perPage"
            >
              <button
                type="button"
                class="icon-btn"
                :disabled="page === 0"
                aria-label="Предыдущая страница кадров"
                @click="turn(-1)"
              >
                <ChevronLeft :size="16" /></button
              ><span>Страница {{ page + 1 }} из {{ Math.ceil(rows.length / perPage) }}</span
              ><button
                type="button"
                class="icon-btn"
                :disabled="(page + 1) * perPage >= rows.length"
                aria-label="Следующая страница кадров"
                @click="turn(1)"
              >
                <ChevronRight :size="16" />
              </button>
            </div>
          </div>
          <label class="mobile-frame"
            >Выбранный кадр<AppSelect
              :model-value="current.id"
              @update:model-value="picked = String($event)"
              ><option
                v-for="f in rows"
                :key="f.id"
                :value="f.id"
              >
                {{ f.name }}
              </option></AppSelect
            ></label
          >
        </template>
      </div>
      <KeepAlive
        ><AnalysisFrameDetail
          v-if="current"
          :key="current.id"
          v-model:tool="tool"
          :frame="current"
          :frames="frames"
          :collection="collection"
          @refresh="emit('refresh')"
      /></KeepAlive>
      <div
        v-if="!current"
        class="no-matches"
      >
        <Search
          :size="23"
          aria-hidden="true"
        /><strong>Подходящих кадров нет</strong>
        <p>Измените имя файла или фильтр.</p>
        <button
          class="secondary"
          type="button"
          @click="resetFilter"
        >
          Сбросить поиск и фильтр
        </button>
      </div>
    </div>
  </section>
</template>
<style scoped>
.frame-browser {
  container-type: inline-size;
}
.section-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  margin: 17px 0 12px;
}
h3,
p {
  margin: 0;
}
h3 {
  font-size: 1.04rem;
}
p {
  color: var(--muted);
  font-size: 0.85rem;
  line-height: 1.45;
  margin-top: 3px;
}
.attention-count {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 32px;
  padding: 4px 10px;
  border: 1px solid #e6d6ad;
  border-radius: 20px;
  color: #764f14;
  background: #fff8e9;
  font-size: 0.81rem;
  cursor: pointer;
}
.attention-count[aria-pressed='true'] {
  border-color: #ad7a20;
}
.frame-grid {
  display: grid;
  grid-template-columns: minmax(210px, 0.75fr) minmax(0, 1.65fr);
  gap: 14px;
  align-items: start;
}
.frame-list {
  border: 1px solid var(--line);
  border-radius: 13px;
  overflow: hidden;
  background: #fbfafc;
  min-width: 0;
}
.list-controls {
  display: grid;
  gap: 7px;
  padding: 11px;
}
.find-frame,
.filter-frame {
  display: flex;
  align-items: center;
  gap: 6px;
  color: var(--muted);
}
.find-frame {
  position: relative;
}
.find-frame svg {
  position: absolute;
  left: 10px;
  pointer-events: none;
}
.find-frame input {
  padding-left: 32px;
  min-height: 34px;
}
.list-controls input,
.list-controls select,
.mobile-frame select {
  min-width: 0;
  width: 100%;
  font-size: 0.84rem;
}
.filter-frame svg {
  flex: none;
}
.file {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  text-align: left;
  background: #fff;
  border: 0;
  border-top: 1px solid #eeeaf1;
  padding: 8px 11px;
  cursor: pointer;
}
.file[aria-pressed='true'] {
  background: #f0eaf6;
  box-shadow: inset 3px 0 #805599;
}
.file:hover {
  background: #f6f1fa;
}
.file:focus-visible {
  outline-offset: -3px;
}
.file .analysis-thumb {
  width: 39px;
  height: 43px;
  flex: none;
}
.file > span:last-child {
  min-width: 0;
  display: grid;
  gap: 3px;
}
.file strong {
  font-size: 0.84rem;
  overflow-wrap: anywhere;
  line-height: 1.25;
  color: #3e3448;
}
.file small,
.pages {
  font-size: 0.75rem;
  color: var(--muted);
}
.file .attention-text {
  color: #855814;
}
.pages {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 8px 11px;
  border-top: 1px solid var(--line);
}
.pages button {
  width: 29px;
  height: 29px;
}
.mobile-frame {
  display: none;
}
.no-matches {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 30px 12px;
  text-align: center;
  border: 1px dashed var(--line);
  border-radius: 13px;
}
@container (max-width:670px) {
  .frame-grid {
    grid-template-columns: 1fr;
  }
  .desktop-frames {
    display: none;
  }
  .mobile-frame {
    display: grid;
    gap: 4px;
    padding: 0 11px 11px;
    color: var(--muted);
    font-size: 0.79rem;
  }
  .list-controls {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@container (max-width:400px) {
  .list-controls {
    grid-template-columns: 1fr;
  }
}
</style>
