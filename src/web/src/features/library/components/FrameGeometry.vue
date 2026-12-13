<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import { FolderOpen, LoaderCircle, CircleAlert } from 'lucide-vue-next';
import { apiData } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';
import { ended, useJobFeed } from '../../jobs/stores/jobFeed';
import { useMaskCropTools } from './maskCropTools';
import OutpaintPreparation from './OutpaintPreparation.vue';
import FrameOutpaint from './FrameOutpaint.vue';
import { framePlacement, needsOutpaint, type FrameCrop } from './cropFrame';
import { outpaintFrameIssue, prepareFrame } from './prepareFrame';
import type { SavedGeometry } from './cropFrame';
import BackgroundRun from './BackgroundRun.vue';

type Destination = {
  profile_id: string;
  draft: string;
  item: string;
  name: string;
  version: number;
  artifact: string | null;
  saved_outpaint: { artifact: string; state: 'accepted' | 'candidate_ready' } | null;
  plan: SavedGeometry | null;
  job: string | null;
};
type Context = {
  version: number;
  normalized: string | null;
  review_state: string | null;
  protection_id: string | null;
  drafts: Destination[];
};
const props = defineProps<{
  asset: string;
  collection: string;
  draft?: string;
  item?: string;
  approveMask: () => Promise<boolean | undefined> | undefined;
  flushMask: () => Promise<boolean> | undefined;
  maskDirty?: boolean;
  maskRevision?: number;
}>();
const emit = defineEmits<{ mask: []; crop: [] }>();
const {
  profileId,
  crop,
  saveForProcessing,
  outpaintDialog,
  outpaintState,
  captionFrame,
  captionFrameLoading,
  edgeConflict,
  cropIssue,
  fittingMargin,
  margin,
  setGuide,
} = useMaskCropTools();
const outpaint = useTemplateRef('outpaint');
const background = useTemplateRef('background');
const outside = computed(() => crop.value && needsOutpaint(crop.value.source, crop.value.rect));
const context = ref<Context>();
const destinations = computed(() =>
  (context.value?.drafts ?? []).filter((row) =>
    props.item ? row.item === props.item : row.profile_id === profileId.value,
  ),
);
const selectionKey = 'frame-outpaint-destination:' + props.asset;
const remembered = sessionStorage.getItem(selectionKey);
const requested = ref('');
const previewItem = ref('');
const choice = computed({
  get() {
    const rows = destinations.value;
    if (props.item || requested.value === 'new') {
      return props.item || 'new';
    }
    const matching = rows.filter((row) =>
      matchesCrop(row.plan, crop.value, context.value?.protection_id),
    );
    const ready = matching.filter((row) => row.saved_outpaint);
    return (
      rows.find((row) => row.item === requested.value)?.item ??
      ready.find((row) => row.item === remembered)?.item ??
      ready[0]?.item ??
      matching.find((row) => row.item === remembered)?.item ??
      matching[0]?.item ??
      rows.find((row) => row.item === remembered)?.item ??
      (rows.length === 1 ? rows[0]!.item : rows.length ? '' : 'new')
    );
  },
  set(item: string) {
    requested.value = item;
    previewItem.value = item;
    if (item && item !== 'new') {
      sessionStorage.setItem(selectionKey, item);
    }
  },
});
const issue = computed(
  () => cropIssue.value ?? (crop.value ? outpaintFrameIssue(crop.value) : null),
);
const savingMargin = ref(false);
const canGenerate = computed(
  () =>
    !!context.value?.normalized &&
    context.value.review_state === 'confirmed' &&
    !props.maskDirty &&
    !savingMargin.value &&
    !issue.value &&
    !edgeConflict.value,
);
const selected = computed(() => destinations.value.find((row) => row.item === choice.value));
function matchesCrop(
  plan: SavedGeometry | null | undefined,
  frame: FrameCrop | undefined,
  protection: string | null | undefined,
) {
  if (
    !plan ||
    !frame ||
    plan.protection_revision_id !== protection ||
    !plan.canvas.every((n, i) => n === frame.target[i])
  ) {
    return false;
  }
  if (plan.frame_rect) {
    return plan.frame_rect.every((n, i) => n === frame.rect[i]);
  }
  const placement = framePlacement(frame);
  return (
    plan.crop_px.every((n, i) => n === placement.crop_px[i]) &&
    plan.offset?.every((n, i) => n === placement.offset[i]) &&
    plan.retained?.every((n, i) => n === placement.retained[i])
  );
}
const currentPlan = computed(() =>
  matchesCrop(selected.value?.plan, crop.value, context.value?.protection_id),
);
const matches = computed(() => selected.value?.plan?.kind === 'canvas' && currentPlan.value);
const previous = computed(() => !!outpaintState.value && !matches.value);
watch(
  [() => selected.value?.item, () => selected.value?.plan?.key],
  () => {
    outpaintState.value = null;
  },
  { flush: 'sync' },
);
let active = true;
onBeforeUnmount(() => {
  active = false;
  captionFrame.value = undefined;
  captionFrameLoading.value = true;
  ++request;
  outpaintState.value = null;
});
const error = ref('');
const feed = useJobFeed();
const job = computed(() => feed.jobs.find((row) => row.id === selected.value?.job));
watch(
  () => job.value?.status,
  (state) => {
    if (state && ended(state)) {
      void refresh();
    }
  },
);
let request = 0;
async function refresh(prefer?: string) {
  const id = ++request;
  try {
    await openSession();
    const data = await apiData<Context>('images/' + props.asset + '/frame-drafts');
    if (id !== request) {
      return;
    }
    if (props.item && !data.drafts.some((d) => d.item === props.item && d.draft === props.draft)) {
      throw new Error('Этот кадр не найден в выбранном наборе.');
    }
    if (prefer) {
      choice.value = prefer;
    }
    context.value = data;
    error.value = '';
  } catch (e) {
    if (id !== request) {
      return;
    }
    error.value = e instanceof Error ? e.message : 'Не удалось загрузить параметры кадра.';
  }
}
async function startOutpaint() {
  previewItem.value = '';
  const frame = crop.value;
  const destination = choice.value;
  const inspect = !!outpaintState.value;
  await refresh();
  await nextTick();
  if (frame === crop.value && !error.value && (!destination || destination === choice.value)) {
    if (background.value && (inspect || !matches.value)) {
      const loaded = await background.value.sync();
      if (
        !loaded ||
        inspect ||
        outpaintState.value ||
        frame !== crop.value ||
        (destination && destination !== choice.value)
      ) {
        return;
      }
    }
    if (matches.value && canGenerate.value) {
      await background.value?.startIfMissing();
    } else {
      await outpaint.value?.generate();
    }
  }
}
async function approveMaskForRun() {
  if (!(await props.approveMask())) {
    return false;
  }
  await refresh();
  return !error.value && context.value?.review_state === 'confirmed';
}
async function fitMarginForRun() {
  const suggested = fittingMargin.value;
  if (
    suggested === null ||
    props.maskDirty ||
    savingMargin.value ||
    context.value?.review_state !== 'confirmed'
  ) {
    throw new Error('Проверьте текущую маску перед изменением запаса.');
  }
  savingMargin.value = true;
  try {
    margin.value = suggested;
    if (!(await props.flushMask())) {
      throw new Error(
        'Не удалось сохранить защитный запас. Проверьте сохранение в редакторе маски.',
      );
    }
    await nextTick();
    await refresh();
  } finally {
    savingMargin.value = false;
  }
}
function editCrop() {
  setGuide(true);
  outpaintDialog.value?.close();
  emit('crop');
}
function backToMask() {
  outpaintDialog.value?.close();
  emit('mask');
}
const savedVariants = computed(() =>
  !props.item && !props.maskDirty && outside.value
    ? (context.value?.drafts ?? []).filter(
        (row) =>
          row.profile_id !== profileId.value &&
          row.saved_outpaint &&
          row.plan?.kind === 'canvas' &&
          matchesCrop(row.plan, crop.value, context.value?.protection_id),
      )
    : [],
);
function chooseResult(item: string) {
  if (savedVariants.value.some((row) => row.item === item)) {
    previewItem.value = item;
  } else {
    choice.value = item;
  }
}
const frameResult = computed(() => {
  const destination = selected.value;
  const sameFrame = currentPlan.value && !props.maskDirty;
  const liveResult =
    sameFrame &&
    (destination?.artifact ||
      outpaintState.value ||
      (matches.value && !background.value?.readyToDisplay));
  const saved =
    savedVariants.value.find((row) => row.item === previewItem.value) ??
    (!liveResult && (!previewItem.value || previewItem.value !== choice.value)
      ? savedVariants.value[0]
      : undefined);
  const preview = saved?.saved_outpaint;
  return {
    artifact:
      preview?.artifact ??
      (sameFrame
        ? outpaintState.value
          ? (background.value?.resultArtifact ?? null)
          : (destination?.artifact ?? null)
        : null),
    state: preview?.state ?? (sameFrame ? outpaintState.value : null),
    loading: !context.value || (!preview && !!matches.value && !background.value?.readyToDisplay),
    error: error.value || (!preview && matches.value ? background.value?.message : '') || '',
    choices: [...destinations.value, ...savedVariants.value].map(({ item, name }) => ({
      item,
      name,
    })),
    choice: saved?.item ?? choice.value,
    savedLink: saved
      ? {
          path: '/collections/' + props.collection + '/drafts',
          query: { draft: saved.draft, item: saved.item },
        }
      : undefined,
    fixed: !!props.item,
    review: context.value?.review_state ?? null,
    warning: background.value?.warning ?? '',
    canAccept: !!background.value?.canAccept && matches.value === true,
    redraw:
      !preview && matches.value && !error.value && canGenerate.value && background.value?.canRedraw
        ? background.value.redraw
        : undefined,
    busy: !!background.value?.busy,
  };
});
watch(
  frameResult,
  (result) => {
    captionFrameLoading.value = result.loading && !result.error;
    captionFrame.value =
      result.artifact && result.choice
        ? { frame_item_id: result.choice, frame_artifact_id: result.artifact }
        : undefined;
  },
  { immediate: true, flush: 'sync' },
);
async function refreshResult() {
  await refresh();
  await nextTick();
  await background.value?.sync();
}
async function applyResult(item: string, artifact: string | null) {
  const frame = crop.value;
  const destination = destinations.value.find((row) => row.item === item);
  if (
    !frame ||
    !context.value ||
    (!destination && item !== 'new') ||
    (props.item && props.item !== item)
  ) {
    throw new Error('Выберите доступный черновик.');
  }
  const [maskSaved, cropSaved] = await Promise.all([props.flushMask(), saveForProcessing()]);
  if (!maskSaved || !cropSaved) {
    throw new Error('Не удалось сохранить маску или рамку. Проверьте правки в редакторе.');
  }
  await refresh();
  await nextTick();
  const data = context.value;
  const protectionId = data.protection_id;
  const current = destinations.value.find((row) => row.item === item);
  const stillCurrent = () =>
    active &&
    frame === crop.value &&
    !props.maskDirty &&
    context.value?.protection_id === protectionId;
  if (
    error.value ||
    !stillCurrent() ||
    (!outside.value && current?.version !== destination?.version)
  ) {
    throw new Error(error.value || 'Кадр изменился. Проверьте результат ещё раз.');
  }
  if (!protectionId || data.review_state !== 'confirmed') {
    throw new Error('Для набора нужна подтверждённая маска.');
  }
  if (outside.value) {
    if (item !== choice.value || !artifact || !currentPlan.value || !background.value || !current) {
      throw new Error('Сначала дождитесь дорисовки по текущей рамке.');
    }
    await background.value.acceptResult(artifact);
    return 'Дорисованный кадр принят для набора «' + current.name + '».';
  }
  if (current && matchesCrop(current.plan, frame, protectionId)) {
    if (current.artifact) {
      choice.value = item;
      return 'Этот кадр уже применён к набору «' + current.name + '».';
    }
    if (current.job) {
      const job =
        feed.jobs.find((row) => row.id === current.job) ??
        (await apiData<{ status: string }>('jobs/' + current.job));
      if (!ended(job.status)) {
        choice.value = item;
        return 'Кадр уже готовится для набора «' + current.name + '».';
      }
    }
  }
  const saved = await prepareFrame(
    props.asset,
    frame,
    current,
    data.version,
    protectionId,
    'crop_scale',
    stillCurrent,
    profileId.value,
  );
  feed.reload();
  await refresh(saved.item_id ?? item);
  return selected.value
    ? 'Готовим кадр для набора «' + selected.value.name + '».'
    : 'Кадр отправлен на подготовку.';
}
defineExpose({
  applyResult,
  startOutpaint,
  frameResult,
  refreshResult,
  chooseResult,
});
watch(
  () => props.maskRevision,
  () => {
    void refresh();
  },
);
onMounted(() => refresh());
</script>
<template>
  <Teleport
    :to="outpaintDialog ?? 'body'"
    :disabled="!outpaintDialog"
  >
    <section
      v-show="!!outpaintDialog"
      class="dialog-body"
    >
      <div
        v-if="error"
        class="load-message"
        role="alert"
      >
        <CircleAlert
          :size="18"
          aria-hidden="true"
        /><span>{{ error }}</span>
        <button
          type="button"
          class="secondary"
          @click="refresh()"
        >
          Обновить
        </button>
      </div>
      <p
        v-else-if="!context || !context.normalized"
        role="status"
        class="load-message"
      >
        <LoaderCircle
          :size="17"
          aria-hidden="true"
        />{{ context ? 'Исходник обрабатывается…' : 'Загружаем параметры кадра…' }}
      </p>
      <template v-if="context?.normalized">
        <div class="dialog-content">
          <p
            v-if="previous"
            class="previous-note"
          >
            Показанный запуск использует прежнюю рамку или маску.
          </p>
          <OutpaintPreparation
            v-if="!error && outpaintDialog && crop && outside && (!matches || !outpaintState)"
            :asset="asset"
            :normalized="context.normalized"
            :frame="crop"
            :revision="context.protection_id"
            :issue="issue"
            :review="context.review_state"
            :dirty="!!maskDirty"
            :has-destination="!!choice"
            :approve-mask="approveMaskForRun"
            :fit-margin="fitMarginForRun"
            @crop="editCrop"
            @mask="backToMask"
          />
          <FrameOutpaint
            ref="outpaint"
            v-if="outside && crop && !edgeConflict && (choice === 'new' || selected)"
            :asset="asset"
            :previous="previous"
            :matched="!!matches"
            :frame="crop"
            :destination="selected"
            :protection-id="context.protection_id"
            :version="context.version"
            :ready="canGenerate && !error"
            :refresh="refresh"
          />
          <BackgroundRun
            ref="background"
            v-if="selected?.plan?.kind === 'canvas'"
            :key="selected.item + selected.plan.key"
            v-show="!!outpaintDialog && (matches || outpaintState)"
            compact
            :view-only="!matches || !canGenerate || !!error"
            @state="outpaintState = $event"
            :collection="collection"
            :draft="selected.draft"
            :item="selected.item"
            :version="selected.version"
            :plan-key="selected.plan.key"
            @changed="refresh()"
          />
        </div>
        <footer class="destination">
          <FolderOpen
            :size="16"
            aria-hidden="true"
          />
          <label v-if="destinations.length && !props.item">
            Набор
            <AppSelect
              v-model="choice"
              aria-label="Сохранить в набор"
            >
              <option
                disabled
                value=""
              >
                Выберите черновик
              </option>
              <option
                v-for="d in destinations"
                :key="d.item"
                :value="d.item"
              >
                {{ d.name }}
              </option>
              <option value="new">Новый черновик</option>
            </AppSelect>
          </label>
          <template v-else
            ><span>Набор</span><strong>{{ selected?.name ?? 'Новый черновик' }}</strong></template
          >
        </footer>
      </template>
    </section>
  </Teleport>
</template>
<style scoped>
.dialog-body {
  overflow-wrap: anywhere;
}
.dialog-content {
  display: grid;
  gap: 14px;
  padding: 17px 19px;
}
.load-message,
.previous-note {
  margin: 0;
  color: var(--muted);
  font-size: 0.84rem;
}
.load-message {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 16px 19px;
}
.load-message svg,
.destination svg {
  flex: none;
}
.load-message span {
  flex: 1;
}
.previous-note {
  border-inline-start: 3px solid #c8b7d7;
  padding-inline-start: 9px;
}
.destination {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 19px;
  border-top: 1px solid #e8e2ec;
  background: #faf9fb;
  color: var(--muted);
  font-size: 0.78rem;
}
.destination label {
  display: flex;
  align-items: center;
  min-width: 0;
  gap: 12px;
  flex: 1;
}
.destination select {
  min-width: 0;
  max-width: 100%;
  margin-inline-start: auto;
  flex: 1;
  min-height: 32px;
  font-size: 0.81rem;
}
.destination strong {
  min-width: 0;
  margin-inline-start: auto;
  color: #57475f;
  font-size: 0.81rem;
  font-weight: 600;
}
@media (max-width: 380px) {
  .dialog-content {
    padding: 14px;
  }
  .destination {
    padding: 9px 14px;
  }
}
</style>
