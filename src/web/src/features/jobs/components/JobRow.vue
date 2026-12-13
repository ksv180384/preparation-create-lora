<script setup lang="ts">
import {
  ArrowUpRight,
  Brush,
  Check,
  ChevronDown,
  CircleAlert,
  Clock3,
  Crop,
  Files,
  ImagePlus,
  ListChecks,
  LoaderCircle,
  Pause,
  Play,
  RotateCw,
  Scan,
  Square,
  TextCursorInput,
  X,
} from 'lucide-vue-next';
import { computed, ref, useTemplateRef } from 'vue';
import { apiFetch } from '../../../shared/api/apiFetch';
import { notify } from '../../../shared/ui/toasts';
import AppTooltip from '../../../shared/ui/AppTooltip.vue';
import {
  hasErrors,
  jobState,
  jobTitle,
  stageLabel,
  statusLabel,
  updatedTime,
} from '../jobPresentation';
import { ended, useJobFeed, type Job } from '../stores/jobFeed';

const props = defineProps<{ job: Job; expanded: boolean }>();
defineEmits<{ toggle: [] }>();
const feed = useJobFeed();
const pending = ref(false);
const retryButton = useTemplateRef<HTMLButtonElement>('retryButton');
const error = ref('');
const active = computed(() => !ended(props.job.status));
const state = computed(() => jobState(props.job));
const badge = computed(() => {
  if (state.value === 'completed') {
    return { icon: Check, tone: 'success' };
  }
  if (state.value === 'cancelled' || state.value === 'cancel_requested') {
    return { icon: X, tone: 'neutral' };
  }
  if (hasErrors(props.job) && !active.value) {
    return { icon: CircleAlert, tone: 'error' };
  }
  if (['paused', 'pause_requested'].includes(state.value)) {
    return { icon: Pause, tone: 'waiting' };
  }
  if (state.value === 'running') {
    return { icon: LoaderCircle, tone: 'running' };
  }
  return { icon: Clock3, tone: 'waiting' };
});
const operationIcon = computed(() => {
  const stages = props.job.stages;
  if (stages.comfy_generate) {
    return props.job.generation_kind === 'scene_removal' ? Brush : ImagePlus;
  }
  if (stages.lm_caption) {
    return TextCursorInput;
  }
  if (stages.transform) {
    return Crop;
  }
  if (stages.yoloe_mask || Object.keys(stages).some((key) => key.startsWith('cv_'))) {
    return Scan;
  }
  if (stages.normalize || stages.thumbnail) {
    return Files;
  }
  return ListChecks;
});
const comfy = computed(() =>
  Boolean(props.job.stages.comfy_generate || props.job.stages.comfy_recover),
);
const source = computed(
  () => props.job.file_name || (props.job.file_count ? 'Файлов · ' + props.job.file_count : ''),
);
const actions = {
  pause: 'Запрошена пауза.',
  resume: 'Задача продолжена.',
  cancel: 'Задача отменена.',
  'retry-failed': 'Для этапов с ошибками создана новая задача.',
};
async function command(action: keyof typeof actions) {
  if (pending.value) {
    return;
  }
  pending.value = true;
  error.value = '';
  try {
    const response = await apiFetch(`/api/jobs/${props.job.id}/${action}`, { method: 'POST' });
    if (!response.ok) {
      const body = await response.json().catch(() => null);
      error.value = body?.error?.message_ru ?? 'Не удалось выполнить команду.';
      return;
    }
    notify(actions[action], 'success');
  } catch {
    error.value = 'Не удалось связаться со студией. Попробуйте ещё раз.';
  } finally {
    feed.reload();
    pending.value = false;
  }
}
</script>
<template>
  <article
    class="job"
    :class="{ expanded }"
    :data-job="job.id"
  >
    <button
      class="job-summary"
      type="button"
      :aria-expanded="expanded"
      :aria-controls="expanded ? 'details-' + job.id : undefined"
      @click="$emit('toggle')"
    >
      <span class="operation">
        <span class="operation-icon"
          ><component
            :is="operationIcon"
            :size="17"
            aria-hidden="true"
        /></span>
        <span class="identity">
          <strong>{{ jobTitle(job) }}</strong>
          <span
            class="source"
            v-if="source"
            >{{ source }}</span
          >
          <span class="collection-mobile">{{ job.collection_name }}</span>
        </span>
      </span>
      <span class="collection">{{ job.collection_name }}</span>
      <span class="state-cell">
        <span
          class="state"
          :class="badge.tone"
          ><component
            :is="badge.icon"
            :size="13"
            aria-hidden="true"
          /><span data-job-status>{{ statusLabel(state) }}</span></span
        >
        <span
          v-if="active && job.total_items > 0"
          class="step-progress"
          >Этапы · {{ job.terminal_items }}/{{ job.total_items }}</span
        >
        <span
          v-if="hasErrors(job) && (active || state === 'cancelled')"
          class="step-error"
          >Есть ошибки</span
        >
      </span>
      <time :datetime="job.updated_at">{{ updatedTime(job.updated_at) }}</time>
      <ChevronDown
        class="chevron"
        :size="16"
        aria-hidden="true"
      />
    </button>
    <div
      v-if="expanded"
      :id="'details-' + job.id"
      class="details"
    >
      <div class="detail-body">
        <section>
          <h3>Этапы обработки</h3>
          <ul class="stages">
            <li
              v-for="(counts, stage) in job.stages"
              :key="stage"
            >
              <span>{{ stageLabel(stage, job) ?? stage }}</span>
              <span class="counts"
                ><span
                  v-for="(count, status) in counts"
                  :key="status"
                  >{{ statusLabel(status) }} · {{ count }}</span
                ></span
              >
            </li>
          </ul>
          <p v-if="!job.total_items">Этапов пока нет.</p>
          <progress
            v-if="active"
            :value="job.percent ?? undefined"
            max="100"
            aria-label="Доля завершённых этапов"
          ></progress>
        </section>
        <section
          v-if="hasErrors(job)"
          class="failures"
        >
          <h3>
            <CircleAlert
              :size="15"
              aria-hidden="true"
            />
            Ошибки
          </h3>
          <p
            v-for="(count, code) in job.errors"
            :key="code"
          >
            {{ job.error_messages?.[code] ?? 'Не удалось завершить обработку.' }} ·
            {{ count }}
          </p>
          <p v-if="!Object.keys(job.errors).length">Подробности ошибки недоступны.</p>
          <p v-if="comfy">Проверьте запуск в ComfyUI перед повторной обработкой.</p>
        </section>
      </div>
      <p
        v-if="job.file_count > 1"
        class="file-stats"
      >
        Успешно обработано файлов · {{ job.completed_files }} из {{ job.file_count
        }}<span v-if="job.failed_files"> · С ошибками · {{ job.failed_files }}</span>
      </p>
      <p
        v-if="active && job.eta_seconds != null"
        class="file-stats"
      >
        Осталось примерно
        {{
          job.eta_seconds < 60 ? job.eta_seconds + ' с' : Math.ceil(job.eta_seconds / 60) + ' мин'
        }}
      </p>
      <div class="detail-foot">
        <RouterLink
          class="collection-link"
          :to="{ name: 'gallery', params: { collection: job.collection_id } }"
          >Открыть коллекцию
          <ArrowUpRight
            :size="14"
            aria-hidden="true"
        /></RouterLink>
        <div
          v-if="(active && job.control !== 'cancel_requested') || (job.counts.failed && !comfy)"
          class="commands"
        >
          <button
            v-if="active && job.control === 'run'"
            type="button"
            class="secondary"
            :disabled="pending"
            @click="command('pause')"
          >
            <Pause :size="14" />Приостановить
          </button>
          <button
            v-if="active && ['paused', 'pause_requested'].includes(job.control)"
            type="button"
            class="secondary"
            :disabled="pending"
            @click="command('resume')"
          >
            <Play :size="14" />Продолжить
          </button>
          <button
            v-if="active && job.control !== 'cancel_requested'"
            type="button"
            class="secondary"
            :disabled="pending"
            @click="command('cancel')"
          >
            <Square :size="13" />Отменить
          </button>
          <button
            v-if="job.counts.failed && !comfy"
            ref="retryButton"
            type="button"
            class="secondary"
            :aria-describedby="'retry-hint-' + job.id"
            :disabled="pending"
            @click="command('retry-failed')"
          >
            <RotateCw :size="14" />Повторить этапы с ошибками
          </button>
          <AppTooltip
            v-if="job.counts.failed && !comfy"
            :id="'retry-hint-' + job.id"
            :anchor="retryButton"
            title="Повторить этапы с ошибками"
            description="Студия создаст отдельную задачу для этапов, которые завершились с ошибкой."
          />
        </div>
      </div>
      <p
        v-if="error"
        role="alert"
      >
        {{ error }}
      </p>
    </div>
  </article>
</template>
<style scoped>
.job {
  background: white;
  border-top: 1px solid var(--line);
}
.job-summary {
  display: grid;
  width: 100%;
  grid-template-columns: var(--job-columns);
  align-items: center;
  gap: 14px;
  padding: 9px 16px;
  min-height: 55px;
  text-align: left;
  color: var(--ink);
}
.job-summary:hover,
.job.expanded .job-summary {
  background: #f8f6fb;
}
.job-summary:focus-visible {
  outline: 2px solid var(--violet);
  outline-offset: -2px;
}
.operation {
  display: flex;
  align-items: center;
  gap: 11px;
  min-width: 0;
}
.operation-icon {
  display: grid;
  place-items: center;
  flex: none;
  width: 32px;
  height: 32px;
  border-radius: 9px;
  background: #f3eff8;
  color: #795799;
}
.identity,
.state-cell {
  min-width: 0;
  display: grid;
  justify-items: start;
  gap: 2px;
}
.identity strong {
  font-weight: 630;
  font-size: 0.9rem;
}
.identity > *,
.collection {
  overflow-wrap: anywhere;
}
.source,
.collection-mobile,
.step-progress,
.step-error,
time {
  font-size: 0.76rem;
  color: var(--muted);
}
.collection {
  font-size: 0.83rem;
  color: var(--muted);
}
.collection-mobile {
  display: none;
}
.state {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.76rem;
  font-weight: 600;
  padding: 3px 8px;
  line-height: 1.35;
  border-radius: 20px;
}
.state svg {
  flex: none;
}
.success {
  color: #226444;
  background: #eaf5ee;
}
.running {
  color: #5b408c;
  background: #f0e9fa;
}
.waiting {
  color: #78571c;
  background: #f9f2df;
}
.neutral {
  color: #625e68;
  background: #f0eef2;
}
.error {
  color: #943d42;
  background: #fbecee;
}
.step-error {
  color: #943d42;
}
time,
.step-progress {
  font-variant-numeric: tabular-nums;
}
.chevron {
  color: var(--muted);
  justify-self: end;
}
.expanded .chevron {
  transform: rotate(180deg);
}
.details {
  padding: 6px 16px 13px 59px;
  background: #f8f6fb;
  font-size: 0.84rem;
}
.detail-body {
  display: flex;
  flex-wrap: wrap;
  column-gap: 30px;
  row-gap: 10px;
}
.detail-body section {
  flex: 1 1 240px;
  min-width: 0;
}
.details h3 {
  font-size: 0.85rem;
  font-weight: 650;
  margin: 0 0 5px;
}
.stages {
  padding: 0;
  margin: 0;
  list-style: none;
}
.details progress {
  display: block;
  width: min(100%, 480px);
  height: 5px;
  margin-top: 6px;
  accent-color: var(--violet);
}
.stages li {
  display: flex;
  justify-content: space-between;
  gap: 8px;
  padding: 3px 0;
  max-width: 480px;
  overflow-wrap: anywhere;
}
.counts {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 2px 10px;
  color: var(--muted);
  font-size: 0.78rem;
}
.failures h3,
.collection-link {
  display: flex;
  align-items: center;
  gap: 5px;
}
.failures {
  color: #863941;
}
.failures p {
  overflow-wrap: anywhere;
}
.failures small {
  color: var(--muted);
}
.file-stats {
  color: var(--muted);
  margin-top: 7px;
}
.detail-foot {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px 14px;
  padding-top: 9px;
}
.collection-link {
  color: #654591;
  font-weight: 600;
}
.commands {
  display: flex;
  gap: 5px;
  flex-wrap: wrap;
}
.commands button {
  min-height: 30px;
  padding: 4px 9px;
  font-size: 0.78rem;
  gap: 5px;
}
@container job-list (max-width: 750px) {
  .collection {
    display: none;
  }
  .collection-mobile {
    display: inline;
  }
}
@container job-list (max-width: 540px) {
  .job-summary {
    padding: 9px 10px;
    gap: 3px 8px;
  }
  .operation {
    grid-column: 1;
    grid-row: 1 / 3;
  }
  .operation-icon {
    display: none;
  }
  .state-cell,
  time {
    grid-column: 2;
    justify-self: end;
    justify-items: end;
  }
  time {
    grid-row: 2;
    font-size: 0.65rem;
  }
  .chevron {
    grid-column: 3;
    grid-row: 1 / 3;
  }
  .details {
    padding: 8px 12px 12px;
  }
}
</style>
