<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import {
  CheckCircle2,
  ChevronDown,
  CircleAlert,
  Clock3,
  LoaderCircle,
  MinusCircle,
  SlidersHorizontal,
} from 'lucide-vue-next';
import RedrawBackgroundButton from './RedrawBackgroundButton.vue';
import { nextOutpaintSeed } from './outpaintSeed';
import OutpaintSeedForm from './OutpaintSeedForm.vue';
import OutpaintResult from './OutpaintResult.vue';
import { outpaintStatus } from './outpaintStatus';
import { apiData, createOnce } from '../../../shared/api/apiData';
import { subscribe } from '../../../shared/realtime/subscription';

const props = defineProps<{
  collection: string;
  draft: string;
  item: string;
  version: number;
  planKey: string;
  compact?: boolean;
  viewOnly?: boolean;
}>();
const emit = defineEmits<{ changed: []; state: [value: string | null] }>();
type Run = {
  qa?: { id: string; integrity_passed: boolean; signals: string[] };
  id: string;
  item_version?: number;
  draft_item_id: string;
  plan_key: string;
  state: string;
  seed: number;
  error: string | null;
  error_message: string | null;
  artifact_id: string | null;
  created_at: string;
  updated_at: string;
};
const run = ref<Run | null>(null);
const seed = ref<number | ''>(42);
const busy = ref(false);
const message = ref('');
const now = ref(Date.now());
const status = computed(() => run.value && outpaintStatus(run.value.state));
const phaseIcons = {
  queued: Clock3,
  working: LoaderCircle,
  ready: CheckCircle2,
  attention: CircleAlert,
  stopped: MinusCircle,
};
const terminal = computed(() => !!status.value?.terminal);
const existingSeed = computed(() =>
  run.value && !['failed', 'cancelled', 'discarded', 'rejected'].includes(run.value.state)
    ? run.value.seed
    : undefined,
);
function display(data: Run | null) {
  if (data && data.id !== run.value?.id) {
    seed.value = data.seed;
  }
  run.value = data;
  emit('state', data?.state ?? null);
}
const elapsed = computed(() => {
  if (!run.value) {
    return 0;
  }
  const end = terminal.value ? Date.parse(run.value.updated_at) : now.value;
  return Math.max(0, Math.floor((end - Date.parse(run.value.created_at)) / 1000));
});
const endpoint = computed(() => 'drafts/' + props.draft + '/items/' + props.item + '/outpaint');
let requestNumber = 0;
let pendingRead: Promise<boolean> | undefined;
let unsubscribe: (() => void) | undefined;
let timer: ReturnType<typeof setInterval> | undefined;

function invalidateRead() {
  ++requestNumber;
  pendingRead = undefined;
}
async function loadRun(request: number) {
  try {
    const data = await apiData<Run | null>(endpoint.value);
    if (request === requestNumber) {
      if (data && data.plan_key !== props.planKey) {
        display(null);
        emit('changed');
        return false;
      }
      const becameTerminal =
        run.value && !terminal.value && data && outpaintStatus(data.state).terminal;
      display(data);
      if (becameTerminal) {
        emit('changed');
      }
      readyToDisplay.value = true;
      message.value = '';
      return true;
    }
  } catch (error) {
    if (request === requestNumber) {
      message.value =
        error instanceof Error ? error.message : 'Не удалось получить состояние дорисовки.';
    }
  }
  return false;
}
function sync() {
  if (!pendingRead) {
    const request = ++requestNumber;
    pendingRead = loadRun(request).finally(() => {
      if (request === requestNumber) {
        pendingRead = undefined;
      }
    });
  }
  return pendingRead;
}

async function startIfMissing() {
  if ((await sync()) && !run.value) {
    await submit('start');
  }
}
const resultArtifact = computed(() =>
  status.value?.phase === 'ready' ? run.value?.artifact_id : null,
);
const readyToDisplay = ref(false);
const canAccept = computed(
  () =>
    run.value?.state === 'candidate_ready' &&
    !!run.value.qa?.integrity_passed &&
    !props.viewOnly &&
    !busy.value,
);
const canRedraw = computed(() => readyToDisplay.value && terminal.value && !props.viewOnly);
function redraw() {
  if (!run.value || !canRedraw.value || busy.value) {
    return;
  }
  seed.value = nextOutpaintSeed(run.value.seed);
  return submit('start');
}
const warning = computed(() =>
  run.value?.qa?.signals.includes('PERSON_OR_BODY_IN_NEW_AREA')
    ? 'Детектор отметил человека в дорисованной области. Проверьте изображение перед принятием.'
    : '',
);
async function acceptResult(artifact: string) {
  if (!canAccept.value || artifact !== resultArtifact.value) {
    throw new Error('Результат изменился. Проверьте изображение ещё раз.');
  }
  if (!(await review('accept'))) {
    throw new Error(message.value || 'Не удалось принять результат.');
  }
}
defineExpose({
  startIfMissing,
  redraw,
  canRedraw,
  busy,
  sync,
  resultArtifact,
  readyToDisplay,
  message: computed(() => message.value || run.value?.error_message || ''),
  canAccept,
  warning,
  acceptResult,
});

async function review(decision: 'accept' | 'reject') {
  const viewed = run.value;
  if (!viewed?.qa || busy.value || props.viewOnly) {
    return;
  }
  busy.value = true;
  try {
    const current = await apiData<Run | null>(endpoint.value);
    if (
      !current ||
      current.id !== viewed.id ||
      current.artifact_id !== viewed.artifact_id ||
      current.qa?.id !== viewed.qa.id ||
      current.plan_key !== props.planKey ||
      current.draft_item_id !== props.item ||
      !current.item_version
    ) {
      throw new Error('Вариант кадра изменился. Откройте актуальный результат.');
    }
    if (current.state !== (decision === 'accept' ? 'accepted' : 'rejected')) {
      if (current.state !== 'candidate_ready') {
        throw new Error('Состояние дорисовки изменилось. Проверьте результат ещё раз.');
      }
      await apiData('generation-runs/' + current.id + '/review', 'POST', {
        decision,
        qa_id: viewed.qa.id,
        artifact_id: viewed.artifact_id,
        expected_version: current.item_version,
      });
    }
    invalidateRead();
    emit('changed');
    await sync();
    return true;
  } catch (error) {
    invalidateRead();
    await sync();
    emit('changed');
    message.value = error instanceof Error ? error.message : 'Не удалось сохранить решение.';
    return false;
  } finally {
    busy.value = false;
  }
}

async function submit(command: 'start' | 'cancel' | 'reconcile') {
  if (
    busy.value ||
    (command === 'start' &&
      (props.viewOnly ||
        seed.value === '' ||
        (run.value && !terminal.value) ||
        seed.value === existingSeed.value))
  ) {
    return;
  }
  const plan = props.planKey;
  busy.value = true;
  try {
    if (command === 'start') {
      const queued = await createOnce<Run>(endpoint.value, {
        expected_version: props.version,
        plan_key: plan,
        seed: seed.value,
      });
      if (props.planKey === plan) {
        display(queued);
      }
    } else if (run.value) {
      await apiData<Run>('generation-runs/' + run.value.id + '/' + command, 'POST');
    }
    invalidateRead();
    emit('changed');
    await sync();
  } catch (error) {
    if (props.planKey === plan) {
      message.value =
        error instanceof Error ? error.message : 'Не удалось выполнить команду дорисовки.';
    }
  } finally {
    busy.value = false;
  }
}

watch(
  () => [props.item, props.planKey],
  () => {
    invalidateRead();
    seed.value = 42;
    display(null);
    void sync();
  },
);
onMounted(() => {
  void sync();
  unsubscribe = subscribe(
    ['collection:' + props.collection],
    (status) => {
      if (status === 'online') {
        void sync();
      }
    },
    (event) => {
      if (
        event &&
        typeof event === 'object' &&
        'type' in event &&
        event.type === 'generation.updated'
      ) {
        void sync();
      }
    },
  );
  timer = setInterval(() => {
    now.value = Date.now();
    if (!terminal.value) {
      void sync();
    }
  }, 3500);
});
onUnmounted(() => {
  invalidateRead();
  unsubscribe?.();
  clearInterval(timer);
});
</script>

<template>
  <section :class="compact ? 'compact-run' : 'panel panel-body'">
    <h3 v-if="!compact">Расширение фона в ComfyUI</h3>
    <template v-if="run">
      <div
        class="run-status"
        :data-phase="status?.phase"
      >
        <strong role="status"
          ><component
            v-if="compact && status"
            :is="phaseIcons[status.phase]"
            :size="16"
            aria-hidden="true"
          />{{ status?.label }}</strong
        >
        <small>Сид {{ run.seed }} · {{ elapsed }} с</small>
      </div>
      <p
        v-if="run.error"
        role="alert"
      >
        {{
          run.error_message ?? 'Не удалось завершить дорисовку. Проверьте историю заданий ComfyUI.'
        }}
      </p>
      <p
        v-if="compact && !terminal && !run.error"
        class="background-note"
      >
        Можно закрыть окно. Статус останется на кнопке дорисовки.
      </p>
      <OutpaintResult
        v-if="run.artifact_id || canRedraw"
        :artifact="run.artifact_id"
        :qa="run.qa"
        :reviewable="run.state === 'candidate_ready' && !viewOnly"
        :busy="busy"
        :compact="compact"
        @review="review"
      >
        <RedrawBackgroundButton
          v-if="canRedraw"
          :busy="busy"
          :accepted="run.state === 'accepted'"
          @click="redraw"
        />
      </OutpaintResult>
      <div class="toolbar">
        <button
          v-if="!terminal && run.state !== 'cancel_pending'"
          class="secondary"
          :disabled="busy"
          @click="submit('cancel')"
        >
          Отменить этот запуск
        </button>
        <button
          v-if="['external_unknown', 'cancel_pending'].includes(run.state)"
          class="secondary"
          :disabled="busy"
          @click="submit('reconcile')"
        >
          Сверить с ComfyUI
        </button>
      </div>
    </template>
    <component
      v-if="!viewOnly && (!run || terminal)"
      :is="compact && run ? 'details' : 'div'"
      class="run-settings"
    >
      <summary v-if="compact && run">
        <SlidersHorizontal
          :size="14"
          aria-hidden="true"
        />Свой сид
        <ChevronDown
          :size="14"
          aria-hidden="true"
        />
      </summary>
      <OutpaintSeedForm
        v-model="seed"
        :busy="busy"
        :variant="!!run"
        :existing-seed="existingSeed"
        @start="submit('start')"
      />
    </component>
    <p
      v-if="message"
      role="alert"
    >
      {{ message }}
    </p>
  </section>
</template>
<style scoped>
.run-status {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 4px 10px;
}
.run-status small {
  color: var(--muted);
  font-variant-numeric: tabular-nums;
}
.compact-run {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px 12px;
}
.compact-run
  > :is(.run-status, .result, [role='alert'], .run-settings:not(details), .run-settings[open]) {
  flex: 1 0 100%;
  min-width: 0;
}
.compact-run details:not([open]) {
  margin-inline-start: auto;
}
.compact-run .run-status {
  align-items: center;
  justify-content: space-between;
  background: #f2effa;
  color: #5f457b;
  border-radius: 9px;
  padding: 9px 11px;
}
.compact-run .run-status strong {
  display: inline-flex;
  align-items: center;
  gap: 7px;
}
.compact-run [data-phase='ready'] {
  background: #edf6f1;
  color: #2e6a51;
}
.compact-run [data-phase='attention'] {
  background: #fcf1e7;
  color: #874f28;
}
.compact-run .run-status small {
  font-size: 0.74rem;
  white-space: nowrap;
  color: inherit;
}
.background-note {
  margin: 0;
  flex-basis: 100%;
  font-size: 0.82rem;
  color: var(--muted);
}
.compact-run .toolbar {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px 10px;
  margin: 0;
}
.compact-run .toolbar:empty {
  display: none;
}
.compact-run .toolbar button {
  min-height: 30px;
  padding: 4px 9px;
  font-size: 0.81rem;
}
.compact-run .run-settings summary {
  display: flex;
  align-items: center;
  gap: 6px;
  width: fit-content;
  color: var(--muted);
  font-size: 0.8rem;
  font-weight: 600;
  cursor: pointer;
  list-style: none;
}
.compact-run .run-settings[open] summary svg:last-child {
  transform: rotate(180deg);
}
.compact-run .run-settings:not(details),
.compact-run .run-settings[open] {
  margin-top: 3px;
  padding-top: 10px;
  border-top: 1px solid var(--line);
}
</style>
