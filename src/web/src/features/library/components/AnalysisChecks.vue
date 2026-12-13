<script setup lang="ts">
import { computed } from 'vue';
import { CopyCheck, Play, ScanFace, ScanSearch, UsersRound } from 'lucide-vue-next';
import { stageNames, type AnalysisFrame, type AnalysisStage } from '../api/collectionAnalysis';
import { ended, type Job } from '../../jobs/stores/jobFeed';
import AnalysisJobProgress from './AnalysisJobProgress.vue';
const props = defineProps<{
  frames: AnalysisFrame[];
  yoloe: boolean;
  runs: Job[];
  submitting: AnalysisStage | null;
  notice: string;
  error: string;
}>();
const emit = defineEmits<{ start: [stage: AnalysisStage] }>();
const checks = computed(() => {
  const rows = props.frames;
  return [
    {
      stage: 'cv_quality',
      icon: CopyCheck,
      description: 'Измеряет резкость и ищет пары одинаковых или похожих изображений.',
      status: 'Измерено кадров',
      count: rows.filter((f) => f.cv_quality).length,
    },
    {
      stage: 'cv_people',
      icon: UsersRound,
      description: 'Считает людей и сохраняет найденные области для ручной проверки.',
      status: 'Есть результат детектора',
      count: rows.filter((f) => f.cv_people).length,
    },
    {
      stage: 'cv_embedding',
      icon: ScanSearch,
      description: 'Сравнивает кадры с выбранными эталонами по лицу или всему изображению.',
      status: 'Сравнено с эталоном',
      count: rows.filter((f) => f.similarity).length,
    },
    ...(props.yoloe
      ? [
          {
            stage: 'cv_yoloe' as const,
            icon: ScanFace,
            description: 'Находит фигуры. Маску нужной фигуры можно подготовить в карточке кадра.',
            status: 'Проверено YOLOE',
            count: rows.filter((f) => f.cv_yoloe).length,
          },
        ]
      : []),
  ] as const;
});
const active = computed(() => props.runs.filter((job) => !ended(job.status)));
const finished = computed(() => props.runs.filter((job) => ended(job.status)));
function title(job: Job) {
  const stage = Object.keys(job.stages).find((key) => key in stageNames) as
    | AnalysisStage
    | undefined;
  return stage ? stageNames[stage] : 'Анализ кадров';
}
</script>
<template>
  <section
    class="checks-panel"
    aria-label="Проверки коллекции"
  >
    <h3>Проверки коллекции</h3>
    <p>Запуск охватывает все исходники. Готовые результаты используются повторно.</p>
    <div class="check-grid">
      <article
        v-for="check in checks"
        :key="check.stage"
      >
        <h4>
          <span class="symbol"
            ><component
              :is="check.icon"
              :size="19"
              aria-hidden="true" /></span
          >{{ stageNames[check.stage] }}
        </h4>
        <p>{{ check.description }}</p>
        <div class="coverage">
          <span>{{ check.status }}</span
          ><b>{{ check.count }} / {{ frames.length }}</b>
        </div>
        <small v-if="check.stage === 'cv_embedding' && !frames.some((f) => f.reference)"
          >Выберите эталон в карточке кадра для сравнения.</small
        >
        <button
          class="secondary"
          type="button"
          :disabled="!!submitting || !frames.length"
          :aria-label="'Запустить: ' + stageNames[check.stage]"
          @click="emit('start', check.stage)"
        >
          <Play
            :size="14"
            aria-hidden="true"
          />{{ submitting === check.stage ? 'Отправляем…' : 'Запустить' }}
        </button>
      </article>
    </div>
    <p
      v-if="notice"
      role="status"
    >
      {{ notice }}
    </p>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <div
      v-if="active.length"
      class="jobs"
    >
      <h4>В работе</h4>
      <AnalysisJobProgress
        v-for="job in active"
        :key="job.id"
        :job="job"
        :title="title(job)"
      />
    </div>
    <details
      v-if="finished.length"
      class="jobs"
    >
      <summary>Последние завершённые задания ({{ finished.length }})</summary>
      <AnalysisJobProgress
        v-for="job in finished"
        :key="job.id"
        :job="job"
        :title="title(job)"
      />
    </details>
  </section>
</template>
<style scoped>
h3,
h4,
p {
  margin: 0;
}
h3 {
  font-size: 1.04rem;
}
h4 {
  font-size: 0.97rem;
}
.checks-panel > p,
article p,
small {
  font-size: 0.85rem;
  color: var(--muted);
  line-height: 1.5;
}
.checks-panel > p {
  margin: 5px 0 12px;
}
.check-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(310px, 100%), 1fr));
  gap: 12px;
}
article {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 10px;
  min-width: 0;
  padding: 16px;
  border: 1px solid var(--line);
  border-radius: 12px;
}
article h4,
article button,
.symbol,
.coverage {
  display: flex;
  align-items: center;
  gap: 8px;
}
.symbol {
  padding: 7px;
  border-radius: 8px;
  background: #f0eaf7;
  color: #654586;
}
.coverage {
  justify-content: space-between;
  align-self: stretch;
  border-top: 1px solid var(--line);
  padding-top: 8px;
  margin-top: auto;
  font-size: 0.81rem;
  color: var(--muted);
}
.coverage b {
  color: #4d3e60;
  white-space: nowrap;
}
.jobs {
  margin-top: 16px;
}
summary {
  cursor: pointer;
  font-size: 0.88rem;
  font-weight: 600;
}
</style>
