<script setup lang="ts">
import { notify } from '../../../shared/ui/toasts';
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import { apiData, createOnce, errorText } from '../../../shared/api/apiData';
import { Save, ShieldCheck, ShieldAlert } from 'lucide-vue-next';
import FitMaskButton from './FitMaskButton.vue';
import PixelDimensionField from '../../../shared/ui/PixelDimensionField.vue';
import CropPreviewPanel from './CropPreviewPanel.vue';
import CropFrameEditor from './CropFrameEditor.vue';
import PlanResultPreview from './PlanResultPreview.vue';
import {
  centeredCrop,
  profileTarget,
  fitCropToMask,
  containsProtection,
  type PixelSize,
  type CropComposition,
  type SavedGeometry,
  type GeometryOption,
  type PixelRect,
} from './cropFrame';

const props = defineProps<{
  draft?: string;
  item?: string;
  inline?: boolean;
  sketchSource?: PixelSize;
  defaultTarget?: PixelSize;
  fixedTarget?: PixelSize;
  multiple?: number;
  readMaskBounds?: () => PixelRect | null;
  maskDirty?: boolean;
  protectionVersion?: number;
  savedPlan?: SavedGeometry | null;
  initialCrop?: CropComposition;
  version: number;
  asset: string;
  normalized: string | null;
}>();
type SavedPlan = { draft_id?: string; item_id?: string; version: number; job_id: string | null };
const emit = defineEmits<{
  changed: [result: SavedPlan];
  reload: [];
  dirty: [value: boolean];
}>();
const approved = ref(false);
const failed = ref(false);
const defaultSide = props.sketchSource ? Math.min(768, ...props.sketchSource) : 768;
let custom: CropComposition | undefined = props.initialCrop;
const modified = ref(false);
watch(modified, (v) => emit('dirty', v));
const w = ref<number | ''>(
  props.fixedTarget?.[0] ??
    props.initialCrop?.target[0] ??
    props.savedPlan?.canvas?.[0] ??
    props.defaultTarget?.[0] ??
    defaultSide,
);
const h = ref<number | ''>(
  props.fixedTarget?.[1] ??
    props.initialCrop?.target[1] ??
    props.savedPlan?.canvas?.[1] ??
    props.defaultTarget?.[1] ??
    defaultSide,
);
const optionGroup = useId();
const options = ref<GeometryOption[]>([]);
const selected = ref<GeometryOption | null>(null);
const crop = ref<PixelRect>([0, 0, 1, 1]);
const target = computed<PixelSize>(() => [Number(w.value), Number(h.value)]);
const sketch = computed(() => {
  const source = props.sketchSource;
  if (!source || !valid.value) {
    return null;
  }
  const rect = centeredCrop(source, target.value, props.multiple);
  return rect
    ? {
        source,
        canvas: target.value,
        crop_px: rect,
        retained: target.value,
        offset: [0, 0] as PixelSize,
      }
    : null;
});
const framing = computed(() =>
  selected.value?.kind === 'crop_scale' ? selected.value : sketch.value,
);
function suggestedCrop(frame: {
  source: PixelSize;
  canvas: PixelSize;
  crop_px: PixelRect;
  protected?: PixelRect;
}) {
  const multiple = props.multiple ?? 1;
  if (frame.crop_px[2] % multiple === 0 && frame.crop_px[3] % multiple === 0) {
    return frame.crop_px;
  }
  const aligned = centeredCrop(frame.source, frame.canvas, multiple);
  if (!aligned) {
    return frame.crop_px;
  }
  if (frame.protected) {
    const [left, top, right, bottom] = frame.protected;
    aligned[0] = Math.max(0, right - aligned[2], Math.min(left, aligned[0]));
    aligned[1] = Math.max(0, bottom - aligned[3], Math.min(top, aligned[1]));
    if (!containsProtection(aligned, frame.protected)) {
      return frame.crop_px;
    }
  }
  return aligned;
}
const resultPlan = computed(() =>
  selected.value?.kind === 'blocked' ? null : (selected.value ?? sketch.value),
);
const safe = computed(
  () =>
    selected.value?.kind !== 'crop_scale' ||
    containsProtection(crop.value, selected.value.protected),
);
const message = ref('');
const confirmed = ref(false);
const mask = ref(false);
const showOriginal = ref(false);
const loading = ref(false);
const saving = ref(false);
const valid = computed(() =>
  [w.value, h.value].every(
    (n) => typeof n === 'number' && n >= 1 && n <= 8192 && n % (props.multiple ?? 1) === 0,
  ),
);
const fitOption = computed(() => {
  const option = selected.value;
  if (option?.kind === 'crop_scale') {
    return option;
  }
  const [tw, th] = option && option.kind !== 'original' ? option.canvas : target.value;
  return options.value.find(
    (o) => o.kind === 'crop_scale' && o.canvas[0] === tw && o.canvas[1] === th,
  );
});
function commitTarget() {
  if (w.value !== '' && h.value !== '') {
    [w.value, h.value] = profileTarget(target.value, props.multiple);
  }
}
const fitUnavailable = computed(() => {
  if (!valid.value) {
    return 'Укажите ширину и высоту результата.';
  }
  if (loading.value || saving.value) {
    return '';
  }
  if (!sketch.value && !fitOption.value) {
    return props.sketchSource || options.value.length
      ? 'Для этого размера подгонка невозможна. Измените пропорции или уменьшите размер результата.'
      : 'Для подгонки нужны маска и рассчитанные варианты кадра.';
  }
  return '';
});
function fitToMask() {
  const frame = sketch.value ?? fitOption.value;
  if (!frame) {
    return notify(
      failed.value
        ? 'Не удалось рассчитать рамку. Повторите предпросмотр в разделе «Размер и обрезка».'
        : fitUnavailable.value,
    );
  }
  try {
    const bounds = sketch.value ? props.readMaskBounds?.() : fitOption.value?.protected;
    if (!bounds) {
      return notify('Сначала обозначьте силуэт кистью или загрузите PNG-маску.');
    }
    const rect = fitCropToMask(frame.source, frame.canvas, bounds, false, props.multiple);
    if (!rect) {
      return notify('Маска с запасом не помещается в рамку. Измените пропорции результата.');
    }
    if (fitOption.value && selected.value !== fitOption.value) {
      select(fitOption.value);
    }
    moveCrop(rect);
    let notice = 'Рамка по маске · ' + rect[2] + ' × ' + rect[3] + ' пикс.';
    if (rect[2] === frame.canvas[0] && rect[3] === frame.canvas[1]) {
      notice += ' Для более тесной обрезки уменьшите размер результата.';
    }
    notify(notice, 'success');
  } catch (error) {
    return notify(error instanceof Error ? error.message : 'Не удалось прочитать маску.', 'error');
  }
}
const labels: Record<string, string> = {
  original: 'Сохранить оригинал',
  crop_scale: 'Кадрирование',
  canvas: 'Расширение фона',
  blocked: 'Расширение пересекает защищённый край',
};
const sides: Record<string, string> = {
  left: 'слева',
  right: 'справа',
  top: 'сверху',
  bottom: 'снизу',
};
let previewNumber = 0;
let timer: ReturnType<typeof setTimeout>;
const path = computed(() =>
  props.draft && props.item
    ? 'drafts/' + props.draft + '/items/' + props.item + '/geometry-plan'
    : 'images/' + props.asset + '/geometry-plan',
);
const savedFrame = computed(() => {
  const saved = props.savedPlan;
  return !props.initialCrop &&
    saved?.kind === 'canvas' &&
    saved.canvas[0] === w.value &&
    saved.canvas[1] === h.value
    ? saved.frame_rect
    : undefined;
});
function targets() {
  const size = [w.value, h.value];
  return props.fixedTarget || props.inline || savedFrame.value || w.value === h.value
    ? [size]
    : [size, [h.value, w.value]];
}
function select(option: GeometryOption) {
  selected.value = option;
  confirmed.value = false;
  if (option.kind === 'blocked') {
    return;
  }
  const saved = props.savedPlan;
  crop.value =
    option.kind === 'crop_scale' &&
    saved?.kind === 'crop_scale' &&
    saved.protection_revision_id === option.protection_revision_id &&
    saved.canvas[0] === option.canvas[0] &&
    saved.canvas[1] === option.canvas[1] &&
    saved.crop_px
      ? [...saved.crop_px]
      : [...(option.kind === 'crop_scale' ? suggestedCrop(option) : option.crop_px)];
  if (
    option.kind === 'crop_scale' &&
    custom &&
    custom.target[0] === option.canvas[0] &&
    custom.target[1] === option.canvas[1]
  ) {
    crop.value = [...custom.rect];
  }
}
function moveCrop(rect: PixelRect) {
  custom = { target: [...(framing.value?.canvas ?? target.value)], rect: [...rect] };
  modified.value = true;
  crop.value = rect;
  confirmed.value = false;
}
async function preview() {
  clearTimeout(timer);
  if (!valid.value || saving.value) {
    return;
  }
  const id = ++previewNumber;
  loading.value = true;
  failed.value = false;
  try {
    const result = await apiData<{ options: GeometryOption[]; review_state: string }>(
      path.value,
      'POST',
      { targets: targets(), expected_version: props.version, frame_rect: savedFrame.value },
    );
    if (id !== previewNumber) {
      return;
    }
    approved.value = result.review_state === 'confirmed';
    options.value = props.fixedTarget
      ? result.options.filter((o) => o.canvas.every((n, i) => n === target.value[i]))
      : result.options;
    const saved = props.savedPlan;
    const preferred =
      options.value.find(
        (option) =>
          saved &&
          option.kind === saved.kind &&
          option.protection_revision_id === saved.protection_revision_id &&
          option.canvas[0] === w.value &&
          option.canvas[1] === h.value &&
          saved.canvas[0] === w.value &&
          saved.canvas[1] === h.value,
      ) ??
      (props.fixedTarget
        ? options.value.find((option) => option.kind === 'crop_scale')
        : undefined) ??
      options.value[1] ??
      options.value[0];
    if (preferred) {
      select(preferred);
    }
    message.value = approved.value ? '' : 'Перед сохранением подтвердите силуэт в редакторе маски.';
  } catch (e) {
    if (id === previewNumber) {
      failed.value = true;
      message.value = errorText(e);
    }
  } finally {
    if (id === previewNumber) {
      loading.value = false;
    }
  }
}
watch(
  [w, h, path, () => props.version, () => props.protectionVersion, () => props.sketchSource],
  () => {
    clearTimeout(timer);
    previewNumber++;
    options.value = [];
    selected.value = null;
    confirmed.value = false;
    failed.value = false;
    loading.value = false;
    message.value = '';
    if (props.sketchSource) {
      if (sketch.value) {
        crop.value =
          custom && custom.target[0] === w.value && custom.target[1] === h.value
            ? [...custom.rect]
            : [...sketch.value.crop_px];
      }
    } else if (props.inline && valid.value) {
      loading.value = true;
      timer = setTimeout(preview, 220);
    }
  },
  { immediate: true },
);
watch(
  () => props.initialCrop,
  (next) => {
    if (!next) {
      return;
    }
    custom = next;
    if (w.value !== next.target[0] || h.value !== next.target[1]) {
      [w.value, h.value] = next.target;
    } else if (fitOption.value) {
      select(fitOption.value);
    } else if (sketch.value) {
      crop.value = [...next.rect];
      confirmed.value = false;
    }
  },
);
watch([w, h], ([width, height]) => {
  if (width !== props.initialCrop?.target[0] || height !== props.initialCrop?.target[1]) {
    modified.value = true;
  }
});
onBeforeUnmount(() => {
  clearTimeout(timer);
  previewNumber++;
});
async function save() {
  if (
    props.maskDirty ||
    props.sketchSource ||
    saving.value ||
    !selected.value ||
    !approved.value ||
    !confirmed.value ||
    !safe.value
  ) {
    return;
  }
  saving.value = true;
  failed.value = false;
  try {
    const data = {
      targets: targets(),
      frame_rect: savedFrame.value,
      expected_version: props.version,
      key: selected.value.key,
      confirmed: true,
      ...(selected.value.kind === 'crop_scale' ? { crop_px: crop.value } : {}),
    };
    const endpoint = path.value + '/confirm';
    const result = props.draft
      ? await apiData<SavedPlan>(endpoint, 'POST', data)
      : await createOnce<SavedPlan>(endpoint, data);
    modified.value = false;
    message.value = 'План сохранён.';
    emit('changed', result);
  } catch (e) {
    failed.value = true;
    message.value = errorText(e);
  } finally {
    saving.value = false;
  }
}
</script>
<template>
  <section
    class="geometry-plan"
    aria-label="План подготовки кадра"
  >
    <div class="geometry-settings">
      <fieldset class="output-size">
        <legend>{{ fixedTarget ? 'Разрешение коллекции' : 'Размер результата' }}</legend>
        <div class="dimensions">
          <PixelDimensionField
            v-model="w"
            label="Ширина"
            name="Ширина холста"
            :min="multiple ?? 1"
            :step="multiple ?? 1"
            :max="8192"
            :disabled="saving || !!fixedTarget"
            @commit="commitTarget"
          />
          <span
            class="times"
            aria-hidden="true"
            >×</span
          >
          <PixelDimensionField
            v-model="h"
            label="Высота"
            name="Высота холста"
            :min="multiple ?? 1"
            :step="multiple ?? 1"
            :max="8192"
            :disabled="saving || !!fixedTarget"
            @commit="commitTarget"
          />
        </div>
        <button
          v-if="!inline || failed"
          class="secondary retry"
          :disabled="saving || loading || !valid"
          @click="preview"
        >
          {{ inline ? 'Повторить предпросмотр' : 'Показать варианты' }}
        </button>
        <p
          v-if="!valid"
          class="setting-note"
        >
          Введите размеры до 8192 пикс.<template v-if="multiple && multiple > 1">
            Шаг профиля — {{ multiple }} пикс.</template
          >
        </p>
      </fieldset>
      <fieldset
        v-if="options.length"
        class="modes"
      >
        <legend>Способ обработки</legend>
        <div class="mode-options">
          <label
            v-for="o in options"
            :key="o.key"
            class="plan-mode"
            :class="{ active: selected?.key === o.key }"
          >
            <input
              type="radio"
              :name="optionGroup"
              :checked="selected?.key === o.key"
              @change="
                select(o);
                modified = true;
              "
              :disabled="saving"
            />
            <span
              >{{ labels[o.kind] }} <small>{{ o.canvas.join(' × ') }}</small></span
            >
          </label>
        </div>
      </fieldset>
      <p
        v-if="loading"
        role="status"
      >
        Рассчитываем варианты…
      </p>
    </div>
    <div
      v-if="inline || selected"
      class="fit-mask"
    >
      <FitMaskButton
        :unavailable="saving || loading || (!sketch && !fitOption)"
        @click="fitToMask"
      />
      <span role="status">{{ fitUnavailable }}</span>
    </div>
    <p v-if="sketchSource && valid && !sketch">
      Уменьшите размер результата, чтобы рамка поместилась в исходник.
    </p>
    <template v-if="resultPlan">
      <label
        v-if="inline && !framing"
        class="plan-choice"
        ><input
          v-model="showOriginal"
          type="checkbox"
        />Показать исходник рядом с результатом</label
      >
      <div
        class="previews"
        :class="{
          paired: !!framing || (inline && showOriginal),
          interactive: !!framing,
        }"
      >
        <CropFrameEditor
          v-if="framing"
          :model-value="crop"
          :src="'/api/media/' + normalized"
          :source="framing.source"
          :target="framing.canvas"
          :multiple="multiple"
          :suggested="suggestedCrop(framing)"
          :protection="selected?.protected"
          :disabled="saving"
          @update:model-value="moveCrop"
        />
        <CropPreviewPanel
          v-else-if="inline && showOriginal"
          title="Исходник"
          :size="resultPlan.source"
          ><img
            class="original-image"
            :src="'/api/media/' + normalized"
            alt="Исходный кадр до обработки"
        /></CropPreviewPanel>
        <PlanResultPreview
          :plan="resultPlan"
          :crop="crop"
          :asset="asset"
          :normalized="normalized"
          :mask="mask"
        >
          <label
            v-if="selected"
            class="plan-choice"
            ><input
              v-model="mask"
              type="checkbox"
            />Показать защиту на результате</label
          >
          <p
            v-if="selected?.kind === 'crop_scale'"
            class="protection"
            :class="{ 'crop-warning': !safe }"
            role="status"
          >
            <component
              :is="safe ? ShieldCheck : ShieldAlert"
              :size="17"
              aria-hidden="true"
            /><span>{{
              safe
                ? 'Защитная область помещается в кадр.'
                : 'Рамка срезает защитную область или её запас. Увеличьте или сдвиньте рамку.'
            }}</span>
          </p>
        </PlanResultPreview>
      </div>
      <p
        v-if="selected?.kind === 'canvas'"
        class="canvas-note"
      >
        Для перемещения рамки выберите размер холста, при котором силуэт помещается в обрезку.
        Фиолетовый — новый фон · {{ (selected.generated_area_ratio * 100).toFixed(1) }}%. Сохранено
        {{ selected.retained.join(' × ') }} пикселей. Смещение {{ selected.offset.join(', ') }}.
        Расширение разрешено
        {{
          Object.keys(sides)
            .filter((s) => selected!.allowed_directions[s])
            .map((s) => sides[s])
            .join(', ') || 'ни в одну сторону'
        }}.
      </p>
      <div
        v-if="selected"
        class="save-bar"
      >
        <label class="plan-choice"
          ><input
            v-model="confirmed"
            :disabled="!safe || saving"
            type="checkbox"
          />Подтверждаю этот вариант</label
        >
        <button
          class="primary save-plan"
          :disabled="maskDirty || !approved || !safe || !confirmed || saving"
          @click="save"
        >
          <Save
            :size="16"
            aria-hidden="true"
          />
          {{
            inline
              ? selected.kind === 'canvas'
                ? 'Сохранить план расширения'
                : 'Сохранить кадр'
              : 'Применить план'
          }}
        </button>
      </div>
    </template>
    <p v-if="selected?.kind === 'blocked'">
      Для этого размера защита пересекает край. Выберите другой размер холста.
    </p>
    <p role="status">{{ message }}</p>
    <button
      v-if="inline && failed"
      class="secondary"
      @click="emit('reload')"
    >
      Обновить параметры кадра
    </button>
  </section>
</template>
<style scoped>
.geometry-plan {
  container-type: inline-size;
}
.geometry-settings {
  display: flex;
  align-items: flex-start;
  flex-wrap: wrap;
  gap: 14px 26px;
  background: #f8f6fa;
  border: 1px solid var(--line);
  border-radius: 11px;
  padding: 13px 15px;
}
.geometry-settings fieldset {
  min-width: 0;
  border: 0;
  padding: 0;
  margin: 0;
}
.geometry-settings legend {
  font-size: 0.87rem;
  font-weight: 670;
  margin-bottom: 7px;
}
.dimensions {
  display: grid;
  grid-template-columns: minmax(76px, 108px) auto minmax(76px, 108px);
  gap: 7px;
  align-items: end;
}
.times {
  display: grid;
  align-items: center;
  height: 34px;
  color: var(--muted);
}
.modes {
  flex: 1;
}
.mode-options {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.plan-mode {
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 6px 10px;
  border: 1px solid var(--line);
  border-radius: 8px;
  cursor: pointer;
  background: white;
  font-size: 0.81rem;
}
.plan-mode span {
  display: grid;
  gap: 1px;
  font-weight: 590;
}
.plan-mode small {
  font-size: 0.72rem;
  color: var(--muted);
  font-variant-numeric: tabular-nums;
  font-weight: 450;
}
.plan-mode input,
.plan-choice input {
  accent-color: var(--violet);
  flex: none;
}
.plan-mode.active {
  background: var(--pale);
  border-color: #b59bcd;
}
.retry,
.setting-note {
  margin-top: 8px;
}
.plan-choice {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 0.85rem;
  line-height: 1.35;
}
.previews {
  margin: 14px 0;
  display: grid;
  gap: 12px;
  align-items: start;
}
.previews.paired {
  grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr);
}
.original-image {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.protection {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 12px 0 0;
  padding-top: 10px;
  border-top: 1px solid var(--line);
  font-size: 0.79rem;
  line-height: 1.5;
  color: #397052;
}
.protection svg {
  flex: none;
}
.protection.crop-warning {
  color: #963d27;
}
.save-bar {
  padding: 14px 0 0;
  border-top: 1px solid var(--line);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
}
.save-plan {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  min-height: 38px;
}
.canvas-note,
.setting-note {
  font-size: 0.84rem;
  line-height: 1.45;
  color: var(--muted);
}
.geometry-plan > p:empty {
  display: none;
}
@container (max-width:580px) {
  .previews.paired {
    grid-template-columns: minmax(0, 1fr);
  }
  .previews.interactive {
    grid-template-areas: 'sourceHead' 'sourceStage' 'resultHead' 'resultStage' 'sourceControls' 'resultControls';
    gap: 0;
    border: 1px solid var(--line);
    border-radius: 11px;
    overflow: hidden;
  }
  .previews.interactive > .preview-panel {
    display: contents;
  }
  .interactive .crop-source :deep(.preview-head) {
    grid-area: sourceHead;
  }
  .interactive .crop-source :deep(.preview-stage) {
    grid-area: sourceStage;
    height: clamp(170px, 25svh, 228px);
  }
  .interactive .result :deep(.preview-head) {
    grid-area: resultHead;
  }
  .interactive .result :deep(.preview-stage) {
    grid-area: resultStage;
    height: clamp(125px, 18svh, 170px);
  }
  .interactive .crop-source :deep(.preview-controls) {
    grid-area: sourceControls;
  }
  .interactive .result :deep(.preview-controls) {
    grid-area: resultControls;
    border-top: 1px solid var(--line);
  }
  .geometry-settings {
    padding: 10px 12px;
    gap: 10px;
  }
  .mode-options {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .plan-mode {
    padding-inline: 7px;
    line-height: 1.2;
  }
  .plan-mode input {
    margin: 0;
  }
  .plan-mode small {
    margin-top: 3px;
  }

  .modes {
    flex-basis: 100%;
  }
  .save-bar .save-plan {
    flex: 1;
    justify-content: center;
  }
}
.fit-mask {
  display: flex;
  align-items: center;
  gap: 8px 12px;
  flex-wrap: wrap;
  margin: 12px 0;
}
.fit-mask span {
  font-size: 0.82rem;
  color: var(--muted);
}
</style>
