<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Square } from 'lucide-vue-next';
import FitMaskButton from './FitMaskButton.vue';
import PreparedFramePicker from './PreparedFramePicker.vue';
import FrameHistoryControls from './FrameHistoryControls.vue';
import PixelDimensionField from '../../../shared/ui/PixelDimensionField.vue';
import CropFrameEditor from './CropFrameEditor.vue';
import PlanResultPreview from './PlanResultPreview.vue';
import FrameSaveError from './FrameSaveError.vue';
import {
  centeredCrop,
  collectionFrameCrop,
  defaultFrameCrop,
  enclosingFrame,
  framePlacement,
  needsOutpaint,
  profileTarget,
  type PixelRect,
  type PixelSize,
} from './cropFrame';
import { useMaskCropTools } from './maskCropTools';
const props = defineProps<{
  asset: string;
  readMaskBounds: () => PixelRect | null;
}>();
const {
  history,
  editingCrop,
  beginCropEdit,
  endCropEdit,
  profile,
  fixedTarget,
  crop,
  normalized,
  protection,
  cropIssue,
  update,
  persistence,
  fitToMask,
  conflictVersion,
  keepCrop,
} = useMaskCropTools();
const w = ref<number | ''>('');
const h = ref<number | ''>('');
watch(
  () => crop.value?.target,
  (target) => {
    if (target) {
      [w.value, h.value] = target;
    }
  },
  { immediate: true },
);
const requested = computed<PixelSize>(() => [Number(w.value), Number(h.value)]);
const multiple = computed(() => profile.value?.dimension_multiple ?? 1);
function suggestedFrame(source: PixelSize, target: PixelSize) {
  if (fixedTarget.value) {
    return collectionFrameCrop(source, null, profile.value, fixedTarget.value).rect;
  }
  const aligned = profileTarget(target, multiple.value);
  return (
    centeredCrop(source, aligned, multiple.value) ?? enclosingFrame(source, aligned, multiple.value)
  );
}
const outside = computed(() => crop.value && needsOutpaint(crop.value.source, crop.value.rect));
const placement = computed(() => crop.value && framePlacement(crop.value));
const recommended = computed(() =>
  crop.value && profile.value?.resolutions.length
    ? defaultFrameCrop(crop.value.source, profile.value)
    : null,
);
function applyRecommended() {
  const frame = recommended.value;
  if (frame) {
    update(frame.rect, frame.target);
  }
}
function square() {
  if (!crop.value) {
    return;
  }
  const [side] = profileTarget(crop.value.target, multiple.value);
  const target: PixelSize = fixedTarget.value ?? [side, side];
  const source = crop.value.source,
    rect = enclosingFrame(source, target, multiple.value);
  const p = protection.value;
  if (p && rect[2] > source[0]) {
    if (p[0] === 0) {
      rect[0] = 0;
    } else if (p[2] === source[0]) {
      rect[0] = source[0] - rect[2];
    }
  }
  if (p && rect[3] > source[1]) {
    if (p[1] === 0) {
      rect[1] = 0;
    } else if (p[3] === source[1]) {
      rect[1] = source[1] - rect[3];
    }
  }
  update(rect, target);
}
function commitTarget() {
  const current = crop.value;
  if (!current) {
    return;
  }
  if (!w.value || !h.value) {
    [w.value, h.value] = current.target;
    return;
  }
  const target = profileTarget(requested.value, multiple.value);
  [w.value, h.value] = target;
  if (target.some((n, i) => n !== current.target[i])) {
    update(suggestedFrame(current.source, target), target);
  }
}
</script>
<template>
  <section
    class="panel panel-body crop-step source-crop"
    @keydown="!editingCrop && history.shortcut($event)"
  >
    <header class="crop-header">
      <h2>Размер и обрезка</h2>
      <template v-if="crop"
        ><PreparedFramePicker :asset="asset" /><FrameHistoryControls
      /></template>
    </header>
    <p
      v-if="profile"
      class="profile-size"
    >
      <strong>{{ profile.family }}</strong>
      <template v-if="fixedTarget">
        · Разрешение коллекции {{ fixedTarget.join(' × ') }} пикс.</template
      >
      <template v-else-if="recommended">
        · Размер профиля {{ recommended.target.join(' × ') }} пикс.
        <button
          v-if="crop && !recommended.target.every((n, i) => n === crop!.target[i])"
          type="button"
          class="secondary"
          @click="applyRecommended"
        >
          Применить размер профиля
        </button>
      </template>
      <template v-else> · Свободный размер</template>
    </p>
    <template v-if="crop && placement">
      <div class="dimensions">
        <PixelDimensionField
          v-model="w"
          label="Ширина результата"
          name="Ширина холста"
          :disabled="!!fixedTarget"
          :min="multiple"
          :step="multiple"
          :max="8192"
          @commit="commitTarget"
        />
        <span aria-hidden="true">×</span>
        <PixelDimensionField
          v-model="h"
          label="Высота результата"
          name="Высота холста"
          :disabled="!!fixedTarget"
          :min="multiple"
          :step="multiple"
          :max="8192"
          @commit="commitTarget"
        />
        <button
          type="button"
          class="secondary"
          @click="square"
        >
          <Square :size="16" />{{
            fixedTarget ? 'Вместить весь исходник' : 'Квадрат со всем исходником'
          }}
        </button>
        <FitMaskButton @click="fitToMask(props.readMaskBounds)" />
      </div>
      <p class="frame-hint">
        Потяните за угол, чтобы изменить размер с сохранением пропорций.
        <template v-if="multiple > 1"
          >Обе стороны рамки и холста округляются до кратных {{ multiple }} пикс.</template
        >
      </p>
      <div class="previews">
        <CropFrameEditor
          :src="'/api/media/' + normalized"
          :model-value="crop.rect"
          :source="crop.source"
          :target="crop.target"
          :multiple="multiple"
          :suggested="suggestedFrame(crop.source, crop.target)"
          extend
          :disabled="false"
          :protection="protection ?? undefined"
          @update:model-value="update($event)"
          @edit-start="beginCropEdit"
          @edit-end="endCropEdit"
        />
        <PlanResultPreview
          :plan="placement"
          :crop="placement.crop_px"
          :asset="asset"
          :normalized="normalized"
          :mask="false"
        />
      </div>
      <p
        v-if="cropIssue"
        class="crop-warning"
        role="status"
      >
        {{ cropIssue.text }} Сдвиньте рамку или нажмите «Подогнать под маску».
      </p>
      <FrameSaveError
        :message="persistence.error.value"
        field="рамку"
        :conflict="conflictVersion !== undefined"
        @retry="keepCrop"
      />
      <p
        v-if="outside"
        class="frame-hint"
      >
        Штриховкой отмечена область за краем исходника ·
        {{ (placement.generated * 100).toLocaleString('ru-RU', { maximumFractionDigits: 1 }) }}%
        кадра.
      </p>
    </template>
    <p
      v-else
      role="status"
    >
      Для обрезки нужен подготовленный исходник. Проверьте загрузку на вкладке «Маска».
    </p>
  </section>
</template>
<style scoped>
.source-crop {
  max-width: 1220px;
  margin-inline: auto;
}
.frame-hint {
  font-size: 0.87rem;
  color: var(--muted);
  margin: 10px 0;
}
.source-crop h2 {
  font-size: 1.16rem;
  margin: 0 auto 0 0;
}
.crop-header {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}
.dimensions {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 9px;
}
.dimensions :deep(.pixel-field) {
  width: 125px;
}
.crop-warning {
  color: #8c4824;
  font-size: 0.86rem;
}
.dimensions > span {
  padding-bottom: 8px;
}
.dimensions .secondary {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 34px;
}
.previews {
  display: grid;
  grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr);
  align-items: start;
  gap: 12px;
  margin: 16px 0;
}
@media (max-width: 720px) {
  .previews {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
