<script setup lang="ts">
import { computed, nextTick, onActivated, onDeactivated, ref, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Copy, Images, Layers3, RefreshCw, ScanSearch } from 'lucide-vue-next';
import CollectionToolPanel from './CollectionToolPanel.vue';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import AnalysisChecks from './AnalysisChecks.vue';
import AnalysisFrames from './AnalysisFrames.vue';
import AnalysisPairs from './AnalysisPairs.vue';
import DatasetRecommendations from './DatasetRecommendations.vue';
import {
  readAnalysis,
  startAnalysis,
  stageNames,
  type AnalysisResults,
  type AnalysisStage,
} from '../api/collectionAnalysis';
import { ended, useJobFeed } from '../../jobs/stores/jobFeed';
const props = defineProps<{ collection: string; selected: string[] }>();
const emit = defineEmits<{ select: [ids: string[]] }>();
const feed = useJobFeed(),
  route = useRoute(),
  router = useRouter();
const data = ref<AnalysisResults>();
const open = ref(false),
  loading = ref(false),
  loadError = ref('');
const submitting = ref<AnalysisStage | null>(null),
  notice = ref(''),
  startError = ref('');
const tabs = [
  { id: 'frames', label: 'Кадры', icon: Images },
  { id: 'pairs', label: 'Пары дублей', icon: Copy },
  { id: 'checks', label: 'Проверки', icon: ScanSearch },
  { id: 'sets', label: 'Подбор набора', icon: Layers3 },
] as const;
type AnalysisTab = (typeof tabs)[number]['id'];
const mode = computed(
  () => tabs.find((tab) => route.hash === '#analysis-' + tab.id)?.id ?? 'frames',
);
function showTab(tab: AnalysisTab) {
  return router.replace({
    query: route.query,
    hash: tab === 'frames' ? '#analysis' : '#analysis-' + tab,
  });
}
const browser = useTemplateRef('browser');
const jobs = computed(() =>
  feed.jobs.filter(
    (job) =>
      job.collection_id === props.collection &&
      Object.keys(job.stages).some((stage) => stage in stageNames),
  ),
);
const runs = computed(() => {
  const seen = new Set<string>();
  return [...jobs.value]
    .sort((a, b) => b.id.localeCompare(a.id))
    .filter((job) => {
      if (!ended(job.status)) {
        return true;
      }
      const stage = Object.keys(job.stages).find((key) => key in stageNames)!;
      if (seen.has(stage)) {
        return false;
      }
      seen.add(stage);
      return true;
    });
});
const activeRuns = computed(() => jobs.value.filter((job) => !ended(job.status)).length);
let requestId = 0;
async function refresh() {
  const req = ++requestId;
  loading.value = true;
  loadError.value = '';
  try {
    const result = await readAnalysis(props.collection);
    if (req === requestId) {
      data.value = result;
    }
  } catch {
    if (req === requestId) {
      loadError.value = data.value
        ? 'Не удалось обновить анализ. Показаны последние загруженные результаты.'
        : 'Не удалось загрузить результаты анализа.';
    }
  } finally {
    if (req === requestId) {
      loading.value = false;
    }
  }
}
onActivated(() => {
  open.value = true;
  void refresh();
});
onDeactivated(() => {
  open.value = false;
  requestId++;
});
watch(
  () =>
    jobs.value
      .filter((job) => ended(job.status))
      .map((job) => job.id + job.version)
      .sort()
      .join(','),
  () => {
    if (open.value) {
      void refresh();
    }
  },
);
async function revealFrame(id?: string, tags = false) {
  if (!tags) {
    await showTab('frames');
  }
  await nextTick();
  await browser.value?.reveal(id, tags);
}
watch(
  [() => route.hash, open, () => !!data.value],
  ([hash, active, ready]) => {
    if (!active || !ready) {
      return;
    }
    if (hash === '#analysis-tags') {
      void revealFrame(undefined, true);
    }
  },
  { flush: 'post' },
);
async function queue(stage: AnalysisStage) {
  if (submitting.value) {
    return;
  }
  submitting.value = stage;
  notice.value = '';
  startError.value = '';
  try {
    const result = await startAnalysis(props.collection, stage);
    const counts = [
      result.queued && 'В очереди — ' + result.queued,
      result.running && 'уже в работе — ' + result.running,
      result.cached && 'с готовым результатом — ' + result.cached,
    ].filter(Boolean);
    notice.value =
      stageNames[result.stage] + '. ' + (counts.join(', ') || 'Нет исходников для запуска') + '.';
    feed.reload();
    await refresh();
  } catch (e) {
    startError.value = e instanceof Error ? e.message : 'Не удалось запустить проверку.';
  } finally {
    submitting.value = null;
  }
}
</script>
<template>
  <CollectionToolPanel
    title="Анализ кадров"
    description="Здесь можно проверить измерения каждого исходника, сравнить похожие изображения и выбрать кадры для набора."
  >
    <template #actions
      ><button
        type="button"
        class="secondary"
        :disabled="loading"
        @click="refresh"
      >
        <RefreshCw
          :size="15"
          aria-hidden="true"
        />{{ loading ? 'Обновляем…' : 'Обновить результаты' }}
      </button></template
    >
    <p
      v-if="loadError"
      role="alert"
      class="load-error"
    >
      {{ loadError }}
      <button
        class="secondary"
        type="button"
        @click="refresh"
      >
        Повторить загрузку
      </button>
    </p>
    <p
      v-if="!data && loading"
      role="status"
    >
      Загружаем результаты анализа…
    </p>
    <EmptyState
      v-else-if="data && !data.frames.length"
      :icon="Images"
      title="В коллекции пока нет исходников"
      description="Добавьте изображения в галерею, чтобы проверить их качество и состав."
      ><RouterLink
        class="secondary"
        :to="{ name: 'gallery', params: { collection } }"
        >В галерею</RouterLink
      ></EmptyState
    >
    <template v-else-if="data">
      <nav
        class="analysis-sections"
        aria-label="Разделы анализа"
      >
        <button
          type="button"
          v-for="tab in tabs"
          :key="tab.id"
          :aria-current="mode === tab.id ? 'page' : undefined"
          @click="showTab(tab.id)"
        >
          <component
            :is="tab.icon"
            :size="16"
            aria-hidden="true"
          />{{ tab.label }}<span v-if="tab.id === 'frames'">{{ data.frames.length }}</span
          ><span v-if="tab.id === 'pairs'">{{ data.duplicates.length }}</span
          ><span v-if="tab.id === 'checks' && activeRuns">{{ activeRuns }} в работе</span>
        </button>
      </nav>
      <AnalysisFrames
        v-show="mode === 'frames'"
        ref="browser"
        :frames="data.frames"
        :collection="collection"
        @refresh="refresh"
      />
      <AnalysisChecks
        v-show="mode === 'checks'"
        :frames="data.frames"
        :yoloe="data.yoloe_available"
        :runs="runs"
        :submitting="submitting"
        :notice="notice"
        :error="startError"
        @start="queue"
      />
      <AnalysisPairs
        v-show="mode === 'pairs'"
        :frames="data.frames"
        :pairs="data.duplicates"
        @frame="revealFrame($event)"
        @checks="showTab('checks')"
      />
      <DatasetRecommendations
        v-show="mode === 'sets'"
        :collection="collection"
        :selected="selected"
        :frames="data.frames"
        @select="emit('select', $event)"
      />
    </template>
  </CollectionToolPanel>
</template>
<style scoped>
.analysis-sections {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  padding-bottom: 12px;
  margin-bottom: 16px;
  border-bottom: 1px solid var(--line);
}
.analysis-sections button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 6px 12px;
  border: 1px solid transparent;
  border-radius: 8px;
  color: #62586c;
  background: transparent;
  font: inherit;
  font-weight: 600;
  font-size: 0.86rem;
  cursor: pointer;
}
.analysis-sections button:hover {
  background: #f6f3f9;
}
.analysis-sections button[aria-current] {
  background: #eee7f5;
  border-color: #dbcee5;
  color: #61417a;
}
.analysis-sections span {
  font-size: 0.76rem;
  padding: 1px 5px;
  border-radius: 5px;
  background: #f3f0f5;
  font-variant-numeric: tabular-nums;
}
.analysis-sections button[aria-current] span {
  background: #fffafee8;
}
.load-error {
  border: 1px solid #e6cdc1;
  padding: 10px 12px;
  border-radius: 9px;
  color: #87472e;
}
</style>
