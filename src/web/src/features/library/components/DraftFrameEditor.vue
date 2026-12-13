<script lang="ts">
export type FrameEditorTool = 'caption' | 'generate' | 'geometry' | 'background' | 'trainer';
</script>
<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, useId, useTemplateRef, watch } from 'vue';
import { Captions, Crop, Expand, Monitor, Sparkles, Save } from 'lucide-vue-next';
import DraftFramePreview from './DraftFramePreview.vue';
import CaptionProposals from './CaptionProposals.vue';
import BackgroundRun from './BackgroundRun.vue';
import TrainerPreview from './TrainerPreview.vue';
import GeometryPlan from './GeometryPlan.vue';
import { useCollectionCrop } from '../api/collectionCrop';
import { defaultFrameCrop, profileTarget, type PixelSize, type SavedGeometry } from './cropFrame';
import type { PreparationProfile } from '../api/preparationProfiles';
import GenerateCaption from './GenerateCaption.vue';
import { apiData, errorText } from '../../../shared/api/apiData';
type Frame = {
  name: string;
  active_caption_id: string | null;
  id: string;
  asset_id: string;
  version: number;
  artifact_id: string | null;
  normalized_id: string | null;
  transform_spec: {
    crop: number[] | null;
    max_edge: number | null;
    plan?: SavedGeometry;
  } | null;
  caption_review_state: string;
};
const props = defineProps<{
  collection: string;
  draft: string;
  profile: string;
  sizing?: Pick<PreparationProfile, 'resolutions' | 'dimension_multiple'>;
  item: Frame;
}>();
const emit = defineEmits<{
  refresh: [];
  dirty: [value: boolean];
  close: [];
  move: [direction: -1 | 1];
}>();
const tool = defineModel<FrameEditorTool>('tool', { required: true });
const tabs = computed(
  () =>
    [
      { id: 'caption', label: 'Описание', icon: Captions },
      { id: 'generate', label: 'Генерация текста', icon: Sparkles },
      { id: 'geometry', label: 'Кадрирование', icon: Crop },
      { id: 'background', label: 'Холст и фон', icon: Expand },
      ...(['flux2-klein-4b', 'universal-image-caption-v1'].includes(props.profile)
        ? [{ id: 'trainer' as const, label: 'Вид тренера', icon: Monitor }]
        : []),
    ] as const,
);
const continueButton = useTemplateRef('continueButton');
const scroller = useTemplateRef('scroller');
const id = useId();
type LeaveAction = 'close' | -1 | 1;
const pendingLeave = ref<LeaveAction | null>(null);
let leaveTrigger: HTMLElement | null = null;
const proposalRefresh = ref(0);
const resultImage = computed(
  () => props.item.artifact_id ?? (!props.item.transform_spec ? props.item.normalized_id : null),
);
function navigateTabs(event: KeyboardEvent) {
  const index = tabs.value.findIndex((t) => t.id === tool.value);
  const last = tabs.value.length - 1;
  const destinations: Record<string, number> = {
    ArrowRight: (index + 1) % (last + 1),
    ArrowLeft: (index + last) % (last + 1),
    Home: 0,
    End: last,
  };
  if (!(event.key in destinations)) {
    return;
  }
  event.preventDefault();
  tool.value = tabs.value[destinations[event.key]].id;
  document.getElementById(id + '-' + tool.value)?.focus({ preventScroll: true });
}
watch(tool, () => {
  if (scroller.value) {
    scroller.value.scrollTop = 0;
  }
});
const collectionCrop = useCollectionCrop(props.collection);
const fixedTarget = computed(() =>
  collectionCrop.snapshot.value?.crop_resolution
    ? profileTarget(
        collectionCrop.snapshot.value.crop_resolution,
        props.sizing?.dimension_multiple ?? 1,
      )
    : undefined,
);
const crop = ref(props.item.transform_spec?.crop?.slice() ?? [0, 0, 1, 1]);
const limit = ref<number | null>(props.item.transform_spec?.max_edge ?? null);
const caption = ref(''),
  error = ref(''),
  busy = ref(false),
  ready = ref(false);
const sourceSize = ref<PixelSize>();
const fromSource = ref(false);
const storedCaption = ref('');
const reviewCaption = computed(
  () =>
    !!storedCaption.value.trim() &&
    ['stale', 'needs_review'].includes(props.item.caption_review_state),
);
const path = 'drafts/' + props.draft + '/items/' + props.item.id;
let timer: ReturnType<typeof setInterval> | undefined;
let captionVersion = props.item.version;
type Change = 'geometry' | 'caption' | 'plan';
const changes = new Set<Change>();
const editedState = ref(false);

function dirty(kind: Change) {
  changes.add(kind);
  editedState.value = true;
  emit('dirty', true);
}
function saved(kind: Change) {
  changes.delete(kind);
  editedState.value = changes.size > 0;
  if (!editedState.value) {
    pendingLeave.value = null;
  }
  emit('dirty', editedState.value);
}
async function refreshCaption() {
  try {
    const result = await apiData<{ text: string | null; version: number; from_source: boolean }>(
      path + '/caption',
    );
    if (changes.has('caption') || result.version < captionVersion) {
      return;
    }
    storedCaption.value = caption.value = result.text ?? '';
    fromSource.value = result.from_source;
    captionVersion = result.version;
    ready.value = true;
  } catch (e) {
    error.value = errorText(e);
  }
}
onMounted(() => {
  void collectionCrop.load().catch(() => {
    error.value = 'Не удалось загрузить разрешение обрезки коллекции.';
  });
  void refreshCaption();
  timer = setInterval(() => {
    if (
      props.item.transform_spec &&
      props.item.transform_spec.plan?.kind !== 'canvas' &&
      !props.item.artifact_id &&
      !editedState.value
    ) {
      emit('refresh');
    }
  }, 1800);
});
watch(
  () => [props.item.version, props.item.active_caption_id] as const,
  ([version, captionId], [, previousCaption]) => {
    if (editedState.value) {
      return;
    }
    if (captionId !== previousCaption) {
      ready.value = false;
      void refreshCaption();
    } else {
      captionVersion = Math.max(captionVersion, version);
    }
  },
);
onUnmounted(() => {
  clearInterval(timer);
  emit('dirty', false);
});
async function save(kind: 'geometry' | 'caption') {
  if (busy.value) {
    return false;
  }
  busy.value = true;
  error.value = '';
  try {
    const data =
      kind === 'geometry'
        ? { crop: crop.value, max_edge: limit.value || null }
        : { text: caption.value };
    const result = await apiData<{ version: number }>(path + '/' + kind, 'PATCH', {
      ...data,
      expected_version: captionVersion,
    });
    captionVersion = result.version;
    saved(kind);
    if (kind === 'caption') {
      fromSource.value = false;
      storedCaption.value = caption.value;
    }
    emit('refresh');
    return true;
  } catch (e) {
    error.value = errorText(e);
    return false;
  } finally {
    busy.value = false;
  }
}
async function requestLeave(action: LeaveAction, discard = false) {
  if (busy.value) {
    return;
  }
  if (action !== 'close' && caption.value !== storedCaption.value && !(await save('caption'))) {
    return;
  }
  if (editedState.value && !discard) {
    leaveTrigger = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    pendingLeave.value = action;
    await nextTick();
    continueButton.value?.focus();
    return;
  }
  if (action === 'close') {
    emit('close');
  } else {
    emit('move', action);
  }
}
async function resume() {
  pendingLeave.value = null;
  await nextTick();
  leaveTrigger?.focus({ preventScroll: true });
}
function requestClose() {
  return pendingLeave.value !== null ? resume() : requestLeave('close');
}
defineExpose({ busy, requestLeave, requestClose });
</script>
<template>
  <div
    class="tool-tabs"
    role="tablist"
    aria-label="Инструменты кадра"
    @keydown="navigateTabs"
  >
    <button
      v-for="tab in tabs"
      :key="tab.id"
      :id="id + '-' + tab.id"
      role="tab"
      type="button"
      :aria-selected="tool === tab.id"
      :aria-controls="id + '-panel'"
      :tabindex="tool === tab.id ? 0 : -1"
      :data-preparation="tab.id"
      @click="tool = tab.id"
    >
      <component
        :is="tab.icon"
        :size="16"
        aria-hidden="true"
      />{{ tab.label }}
    </button>
  </div>
  <div
    v-if="pendingLeave !== null"
    class="unsaved"
    role="group"
    aria-label="Несохранённые изменения"
  >
    <strong>{{
      pendingLeave === 'close'
        ? 'Закрыть без сохранения правок?'
        : 'Перейти к другому кадру без сохранения правок обрезки или холста?'
    }}</strong>
    <button
      ref="continueButton"
      type="button"
      class="secondary"
      @click="resume"
    >
      Продолжить работу
    </button>
    <button
      type="button"
      class="discard"
      @click="requestLeave(pendingLeave, true)"
    >
      {{ pendingLeave === 'close' ? 'Закрыть без сохранения' : 'Перейти без сохранения' }}
    </button>
  </div>
  <div
    ref="scroller"
    class="editor-scroll"
  >
    <div class="editor-body">
      <DraftFramePreview
        :source="item.normalized_id ?? item.asset_id"
        :result="resultImage"
        :collection="collection"
        :asset="item.asset_id"
        :draft="draft"
        :item="item.id"
        :locked="editedState || busy"
        @source-size="sourceSize = $event"
      />
      <div
        class="tool-panel"
        role="tabpanel"
        :id="id + '-panel'"
        :aria-labelledby="id + '-' + tool"
        tabindex="0"
      >
        <p
          v-if="error"
          role="alert"
        >
          {{ error }}
        </p>
        <form
          v-show="tool === 'caption'"
          class="caption-form"
          @submit.prevent="save('caption')"
        >
          <h3><label :for="id + '-caption-text'">Подпись итогового кадра</label></h3>
          <p class="hint">
            {{
              fromSource && storedCaption
                ? 'Описание из исходника войдёт в экспорт рядом с изображением.'
                : 'Этот текст войдёт в набор как TXT-файл рядом с изображением.'
            }}
          </p>
          <p
            v-if="reviewCaption"
            class="review-note"
          >
            Изображение изменилось после сохранения описания. Сверьте текст с кадром.
          </p>
          <textarea
            :id="id + '-caption-text'"
            v-model="caption"
            rows="7"
            :disabled="busy || !ready"
            @input="caption === storedCaption ? saved('caption') : dirty('caption')"
          />
          <div class="caption-actions">
            <span
              v-if="ready"
              class="caption-state"
              >{{
                caption !== storedCaption
                  ? 'Есть несохранённые правки'
                  : reviewCaption
                    ? 'Ожидает сверки'
                    : storedCaption
                      ? 'Описание сохранено'
                      : 'Пока без описания'
              }}</span
            >
            <button
              v-if="reviewCaption || caption !== storedCaption"
              class="primary"
              :disabled="busy || !ready"
            >
              <Save :size="15" />{{
                caption !== storedCaption ? 'Сохранить описание' : 'Описание подходит'
              }}
            </button>
          </div>
        </form>
        <div
          v-show="tool === 'generate'"
          class="tool-stack"
        >
          <GenerateCaption
            :draft="draft"
            :item="item.id"
            :version="item.version"
            :dirty="editedState || !ready || (!!item.transform_spec && !item.artifact_id)"
            @complete="
              proposalRefresh++;
              emit('refresh');
            "
          />
          <p
            v-if="editedState || (!!item.transform_spec && !item.artifact_id)"
            class="hint"
          >
            {{
              editedState
                ? 'Сохраните правки кадра, чтобы сгенерировать новое описание.'
                : 'Генерация текста станет доступна, когда будет готово изображение.'
            }}
          </p>
          <CaptionProposals
            :draft="draft"
            :item="item.id"
            :version="item.version"
            :active="tool === 'generate'"
            :refresh-key="proposalRefresh"
            :dirty="editedState"
            @changed="emit('refresh')"
          />
        </div>
        <section v-show="tool === 'geometry'">
          <h3>Область обрезки</h3>
          <p
            v-if="fixedTarget"
            class="hint"
          >
            Для коллекции задано разрешение
            <strong>{{ fixedTarget.join(' × ') }} пикс.</strong> Положение рамки можно изменить в
            рабочем окне.
          </p>
          <p
            v-else
            class="hint"
          >
            Потяните рамку в рабочем окне или задайте её координаты ниже.
          </p>
          <RouterLink
            v-if="!editedState && !busy"
            class="secondary crop-link"
            :to="{
              name: 'viewer',
              params: { collection, asset: item.asset_id },
              query: { draft, item: item.id },
              hash: '#crop',
            }"
            ><Crop :size="15" />Открыть рамку обрезки</RouterLink
          >
          <form
            v-if="collectionCrop.snapshot.value && !fixedTarget"
            class="crop-form"
            @submit.prevent="save('geometry')"
          >
            <p class="hint">
              Значения от 0 до 1 задают долю исходного размера. Например, ширина 0,5 оставляет
              половину изображения.
            </p>
            <div class="fields">
              <label
                v-for="(label, index) in ['Слева', 'Сверху', 'Ширина', 'Высота']"
                :key="label"
                >{{ label }} (0–1)<input
                  v-model.number="crop[index]"
                  :disabled="busy || !ready"
                  type="number"
                  step="any"
                  min="0"
                  max="1"
                  required
                  @input="dirty('geometry')"
              /></label>
              <label class="wide"
                >Максимальная сторона, пиксели<input
                  v-model.number="limit"
                  :disabled="busy || !ready"
                  type="number"
                  min="1"
                  placeholder="Исходный размер"
                  @input="dirty('geometry')"
              /></label>
            </div>
            <button
              class="primary"
              :disabled="busy || !ready"
            >
              Сохранить обрезку
            </button>
          </form>
        </section>
        <section
          v-show="tool === 'background'"
          class="tool-stack"
        >
          <BackgroundRun
            v-if="item.transform_spec?.plan?.kind === 'canvas'"
            :draft="draft"
            :item="item.id"
            :version="item.version"
            :collection="collection"
            :plan-key="item.transform_spec.plan.key"
            @changed="emit('refresh')"
          />
          <div>
            <h3>Подготовка холста</h3>
            <p class="hint">
              Укажите размер и сравните варианты. При выборе расширения холста здесь появится
              дорисовка фона через ComfyUI.
            </p>
            <GeometryPlan
              v-if="
                collectionCrop.snapshot.value &&
                (sourceSize || !sizing?.resolutions.length || !item.normalized_id)
              "
              :multiple="sizing?.dimension_multiple ?? 1"
              :fixed-target="fixedTarget"
              :default-target="
                sourceSize && sizing?.resolutions.length
                  ? defaultFrameCrop(sourceSize, sizing).target
                  : undefined
              "
              :saved-plan="item.transform_spec?.plan"
              :draft="draft"
              :item="item.id"
              :version="item.version"
              :asset="item.asset_id"
              :normalized="item.normalized_id"
              @dirty="$event ? dirty('plan') : saved('plan')"
              @changed="emit('refresh')"
            />
          </div>
        </section>
        <TrainerPreview
          v-if="tool === 'trainer'"
          :draft="draft"
          :item="item.id"
          :version="item.version"
        />
      </div>
    </div>
  </div>
</template>
<style scoped>
.caption-actions,
.tool-tabs,
.unsaved {
  display: flex;
  align-items: center;
  gap: 10px;
}
.tool-tabs {
  flex-wrap: wrap;
  gap: 3px;
  padding: 4px 18px 10px;
  border-bottom: 1px solid var(--line);
}
.tool-tabs button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 34px;
  padding: 5px 11px;
  border-radius: 7px;
  color: var(--muted);
  font-size: 0.84rem;
  font-weight: 600;
}
.tool-tabs button:hover {
  background: #f6f3f8;
}
.tool-tabs button[aria-selected='true'] {
  background: #eee6f6;
  color: #5e3680;
}
.editor-scroll {
  overflow: auto;
  overscroll-behavior: contain;
  flex: 1;
  min-height: 0;
  background: #f8f7fa;
}
.editor-body {
  min-height: 100%;
  display: grid;
  grid-template-columns: minmax(210px, 0.75fr) minmax(0, 1.45fr);
  align-content: start;
  gap: 18px;
  padding: 18px 20px;
}
.tool-panel {
  min-width: 0;
  align-self: start;
  border: 1px solid var(--line);
  border-radius: 11px;
  padding: 16px;
  background: white;
}
.tool-panel :deep(h3) {
  margin: 0 0 7px;
  font-size: 1rem;
  line-height: 1.35;
}
.tool-stack {
  display: grid;
  gap: 18px;
}
.tool-stack > * + * {
  padding-top: 15px;
  border-top: 1px solid var(--line);
}
.hint {
  color: var(--muted);
  font-size: 0.83rem;
  line-height: 1.5;
  margin: 0 0 12px;
}
.caption-form textarea {
  width: 100%;
  min-height: 7rem;
  resize: vertical;
  font: inherit;
  line-height: 1.5;
  padding: 10px 12px;
}
.caption-actions {
  flex-wrap: wrap;
  justify-content: space-between;
  margin-top: 8px;
}
.caption-state {
  color: var(--muted);
  font-size: 0.78rem;
}
.caption-actions .primary,
.crop-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.review-note,
.unsaved {
  background: #fff3de;
  color: #794d17;
  padding: 9px 12px;
  font-size: 0.84rem;
}
.review-note {
  border-radius: 7px;
}
.unsaved {
  flex-wrap: wrap;
  padding-inline: 20px;
}
.unsaved strong {
  margin-right: auto;
}
.discard {
  color: #94384a;
  padding: 7px;
}
.crop-form {
  margin-top: 14px;
  padding-top: 14px;
  border-top: 1px solid var(--line);
}
.fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 9px;
  margin: 0 0 12px;
}
.fields label {
  display: grid;
  gap: 4px;
  font-size: 0.81rem;
  font-weight: 600;
}
.fields input {
  width: 100%;
  min-width: 0;
}
.fields .wide {
  grid-column: 1 / -1;
}
@media (max-width: 670px) {
  .tool-tabs {
    padding: 4px 8px 7px;
    gap: 2px;
  }
  .tool-tabs button {
    padding: 4px 6px;
    gap: 4px;
    min-height: 30px;
    font-size: 0.78rem;
  }
  .editor-body {
    grid-template-columns: minmax(0, 1fr);
    gap: 10px;
    padding: 10px;
  }
  .tool-panel {
    padding: 12px;
  }
}
</style>
