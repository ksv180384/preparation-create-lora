<script setup lang="ts">
import { brushReachesImage, type MaskPoint } from './maskStroke';
import FrameSaveError from './FrameSaveError.vue';
import FrameCropOverlay from './FrameCropOverlay.vue';
import { useFrameAutosave } from './useFrameAutosave';
import { useMaskCropTools } from './maskCropTools';
import FrameWorkspace from './FrameWorkspace.vue';
import MaskOptionButton from './MaskOptionButton.vue';
import FramePersonCount from './FramePersonCount.vue';
import { useFrameVisibility } from './frameVisibility';
import FitMaskButton from './FitMaskButton.vue';
import MaskOutpaintButton from './MaskOutpaintButton.vue';
import SceneRemovalButton from './SceneRemovalButton.vue';
import { Layers3, Settings2, ScanFace } from 'lucide-vue-next';
import MaskImport from './MaskImport.vue';
import AppToast from '../../../shared/ui/AppToast.vue';
import FigureBoxes from './FigureBoxes.vue';
import { useCharacterMask } from './useCharacterMask';
import { maskFile, saveMaskProposal, type MaskProposal } from '../api/yoloe';
import ContextHint from '../../../shared/ui/ContextHint.vue';
import { useFrameVersion } from './frameVersions';
import { openSession } from '../../../shared/api/session';
import MaskWorksurface from './MaskWorksurface.vue';
import type { MaskTool } from './MaskToolPalette.vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { MaskChanged, readProtection, writeProtection, type CurrentMask } from '../api/protection';
import { notify } from '../../../shared/ui/toasts';

import type { PixelSize, PixelRect } from './cropFrame';
const props = defineProps<{
  asset: string;
  collection: string;
  name: string;
  inStudio?: boolean;
  tabActive?: boolean;
  inspectorTarget?: HTMLElement | null;
  startOutpaint: () => Promise<void> | undefined;
}>();
const emit = defineEmits<{
  dirty: [value: boolean];
  saved: [];
  dimensions: [size: PixelSize];
}>();
const snapshot = useFrameVersion('mask');
const cropTools = useMaskCropTools();
const { crop, guide, showGuide, fitToMask } = cropTools;
const active = ref<string | null>(null),
  ready = ref(false);
const { visible, choose: chooseMaskVisibility } = useFrameVisibility(
  'frame-mask-visible',
  props.asset,
);
const uploadGeneration = ref(0);
const overlay = '#b46dff';
type Stroke = { erase: boolean; diameter: number; points: MaskPoint[] };
const canvas = ref<HTMLCanvasElement>();
const normalizedId = ref('');
const normalized = computed(() => (normalizedId.value ? '/api/media/' + normalizedId.value : ''));
const width = ref(0),
  height = ref(0),
  diameter = ref(Number(localStorage.getItem('mask-brush-diameter')) || 15);
watch(diameter, (value) => localStorage.setItem('mask-brush-diameter', String(value)));
const lastTool = sessionStorage.getItem('frame-tool:' + props.asset);
const tool = ref<MaskTool>(lastTool === 'eraser' || lastTool === 'hand' ? lastTool : 'brush');
const { margin } = cropTools;
watch(tool, (value) => sessionStorage.setItem('frame-tool:' + props.asset, value));
const version = ref(0),
  conflictVersion = ref(0),
  busy = ref(true),
  message = ref('');
const validMargin = computed(
  () => Number.isFinite(margin.value) && margin.value >= 0 && margin.value <= 0.5,
);
const strokes: Stroke[] = [];
const autosave = useFrameAutosave(
  () => snapshot.serialize(save),
  (text) => notify(text, 'error'),
);
watch(autosave.pending, (v) => emit('dirty', v), { flush: 'sync' });
watch(
  margin,
  () => {
    if (ready.value) {
      if (validMargin.value) {
        localStorage.setItem('frame-margin:' + props.asset, String(margin.value));
      }
      autosave.schedule();
    }
  },
  { flush: 'sync' },
);
let base: HTMLCanvasElement;
const pointer = ref<number | null>(null);
// Delay the undo entry until a stroke started in the workspace reaches a mask pixel.
let outsidePoint: MaskPoint | null = null;

function setProtection(mask: CurrentMask | null) {
  if (!mask) {
    cropTools.maskBounds.value = null;
    cropTools.protection.value = null;
    return;
  }
  const [w, h] = [width.value, height.value];
  const [l, t, r, b] = mask.bounds;
  const bounds: PixelRect = [
    Math.round(l * w),
    Math.round(t * h),
    Math.round(r * w),
    Math.round(b * h),
  ];
  cropTools.maskBounds.value = bounds;
  const pad = Math.ceil(Number(mask.margin) * Math.min(w, h));
  cropTools.protection.value = [
    Math.max(0, bounds[0] - pad),
    Math.max(0, bounds[1] - pad),
    Math.min(w, bounds[2] + pad),
    Math.min(h, bounds[3] + pad),
  ];
}
async function initialize() {
  ready.value = false;
  busy.value = true;
  message.value = '';
  try {
    await openSession();
    const data = await readProtection(props.asset);
    active.value = data.mask?.id ?? null;
    if (!data.normalized) {
      throw new Error('Дождитесь нормализации изображения.');
    }
    const image = new Image();
    image.src = '/api/media/' + data.normalized;
    await image.decode();
    normalizedId.value = data.normalized;
    width.value = image.naturalWidth;
    height.value = image.naturalHeight;
    emit('dimensions', [width.value, height.value]);
    await cropTools.initialize(
      [width.value, height.value],
      data.normalized,
      data.crop,
      data.crop_version,
    );
    version.value = data.version;
    base = document.createElement('canvas');
    base.width = width.value;
    base.height = height.value;
    const current = data.mask;
    setProtection(null);
    if (current) {
      margin.value = Number(current.margin);
      const mask = new Image();
      mask.src = `/api/images/${props.asset}/protection/mask?current=${current.id}`;
      await mask.decode();
      base = maskLayer(mask);
    }
    strokes.length = 0;
    cropTools.history.forgetMask();
    conflictVersion.value = 0;
    ready.value = true;
    await nextTick();
    redraw();
    setProtection(current);
  } catch (error) {
    message.value = error instanceof Error ? error.message : 'Не удалось открыть маску.';
  } finally {
    busy.value = false;
  }
}
onMounted(initialize);
function paint(ctx: CanvasRenderingContext2D, stroke: Stroke, start = 0) {
  const points = stroke.points;
  ctx.globalCompositeOperation = stroke.erase ? 'destination-out' : 'source-over';
  ctx.strokeStyle = ctx.fillStyle = overlay;
  ctx.lineWidth = stroke.diameter;
  ctx.lineCap = ctx.lineJoin = 'round';
  ctx.beginPath();
  const [x, y] = points[start];
  if (points.length === 1) {
    ctx.arc(x, y, stroke.diameter / 2, 0, Math.PI * 2);
    ctx.fill();
  } else {
    ctx.moveTo(x, y);
    for (const [px, py] of points.slice(start + 1)) {
      ctx.lineTo(px, py);
    }
    ctx.stroke();
  }
}
function redraw() {
  if (!canvas.value || !base) {
    return;
  }
  const ctx = canvas.value.getContext('2d')!;
  ctx.globalCompositeOperation = 'source-over';
  ctx.clearRect(0, 0, base.width, base.height);
  ctx.drawImage(base, 0, 0);
  for (const stroke of strokes) {
    paint(ctx, stroke);
  }
}
function point(e: PointerEvent): MaskPoint {
  const rect = canvas.value!.getBoundingClientRect();
  return [
    ((e.clientX - rect.left) * width.value) / rect.width,
    ((e.clientY - rect.top) * height.value) / rect.height,
  ];
}
function down(e: PointerEvent) {
  if (
    !ready.value ||
    !visible.value ||
    busy.value ||
    tool.value === 'hand' ||
    pointer.value !== null ||
    !e.isPrimary ||
    e.button !== 0
  ) {
    return;
  }
  const origin = point(e);
  message.value = '';
  pointer.value = e.pointerId;
  canvas.value!.focus({ preventScroll: true });
  canvas.value!.setPointerCapture(e.pointerId);
  if (brushReachesImage(origin, origin, [width.value, height.value], diameter.value)) {
    beginStroke(origin);
  } else {
    outsidePoint = origin;
  }
}
function beginStroke(origin: MaskPoint) {
  outsidePoint = null;
  const stroke = { erase: tool.value === 'eraser', diameter: diameter.value, points: [origin] };
  strokes.push(stroke);
  paint(canvas.value!.getContext('2d')!, stroke);
}
function move(e: PointerEvent) {
  if (e.pointerId !== pointer.value) {
    return;
  }
  const next = point(e);
  if (outsidePoint) {
    if (!brushReachesImage(outsidePoint, next, [width.value, height.value], diameter.value)) {
      outsidePoint = next;
      return;
    }
    beginStroke(outsidePoint);
  }
  const stroke = strokes[strokes.length - 1];
  const last = stroke.points[stroke.points.length - 1];
  if (last[0] === next[0] && last[1] === next[1]) {
    return;
  }
  stroke.points.push(next);
  paint(canvas.value!.getContext('2d')!, stroke, stroke.points.length - 2);
}
function finish(e: PointerEvent) {
  if (e.pointerId === pointer.value) {
    if (e.type === 'pointerup') {
      move(e);
    }
    endStroke();
  }
}
function endStroke() {
  const id = pointer.value;
  if (id === null) {
    return;
  }
  pointer.value = null;
  if (canvas.value?.hasPointerCapture(id)) {
    canvas.value.releasePointerCapture(id);
  }
  if (!outsidePoint) {
    const stroke = strokes[strokes.length - 1];
    cropTools.history.record({
      kind: 'mask',
      undo: () => {
        strokes.pop();
        replay();
      },
      redo: () => {
        strokes.push(stroke);
        replay();
      },
    });
    autosave.schedule();
  }
  outsidePoint = null;
}
function replay() {
  message.value = '';
  redraw();
  autosave.schedule();
}
function readMaskBounds(): PixelRect | null {
  if (!ready.value || !canvas.value) {
    return null;
  }
  if (!validMargin.value) {
    throw new Error('Для подгонки укажите защитный запас от 0 до 0,5.');
  }
  const ctx = canvas.value.getContext('2d')!;
  const w = width.value,
    h = height.value;
  let left = w,
    top = h,
    right = 0,
    bottom = 0;
  // Read strips on demand so fitting a large image doesn't allocate a second full-size canvas.
  for (let y = 0; y < h; y += 64) {
    const rows = Math.min(64, h - y);
    const pixels = ctx.getImageData(0, y, w, rows).data;
    for (let row = 0; row < rows; row++) {
      const offset = row * w * 4 + 3;
      let first = 0;
      while (first < w && pixels[offset + first * 4] < 128) {
        first++;
      }
      if (first === w) {
        continue;
      }
      let last = w - 1;
      while (last > first && pixels[offset + last * 4] < 128) {
        last--;
      }
      left = Math.min(left, first);
      right = Math.max(right, last + 1);
      top = Math.min(top, y + row);
      bottom = y + row + 1;
    }
  }
  if (right === 0) {
    return null;
  }
  const pad = Math.ceil(margin.value * Math.min(w, h));
  return [
    Math.max(0, left - pad),
    Math.max(0, top - pad),
    Math.min(w, right + pad),
    Math.min(h, bottom + pad),
  ];
}

async function drawingPng() {
  const binary = document.createElement('canvas');
  binary.width = width.value;
  binary.height = height.value;
  const ctx = binary.getContext('2d')!;
  const pixels = canvas.value!.getContext('2d')!.getImageData(0, 0, width.value, height.value);
  let filled = false;
  for (let i = 0; i < pixels.data.length; i += 4) {
    pixels.data[i] = pixels.data[i + 1] = pixels.data[i + 2] = pixels.data[i + 3] >= 128 ? 255 : 0;
    filled ||= pixels.data[i] === 255;
    pixels.data[i + 3] = 255;
  }
  if (!filled) {
    return null;
  }
  ctx.putImageData(pixels, 0, 0);
  const png = await new Promise<Blob | null>((resolve) => binary.toBlob(resolve, 'image/png'));
  if (!png) {
    throw new Error('Не удалось собрать PNG.');
  }
  return png;
}
function maskLayer(image: HTMLImageElement | ImageBitmap, validate = false) {
  const layer = document.createElement('canvas');
  layer.width = width.value;
  layer.height = height.value;
  const ctx = layer.getContext('2d')!;
  ctx.drawImage(image, 0, 0);
  const pixels = ctx.getImageData(0, 0, layer.width, layer.height);
  for (let i = 0; i < pixels.data.length; i += 4) {
    const value = pixels.data[i];
    if (
      validate &&
      ((value !== 0 && value !== 255) ||
        pixels.data[i + 1] !== value ||
        pixels.data[i + 2] !== value ||
        pixels.data[i + 3] !== 255)
    ) {
      throw new Error('В PNG нужны непрозрачные белые и чёрные пиксели.');
    }
    pixels.data[i + 3] = value;
    pixels.data[i] = 180;
    pixels.data[i + 1] = 109;
    pixels.data[i + 2] = 255;
  }
  ctx.putImageData(pixels, 0, 0);
  return layer;
}
let importing: Promise<void> | undefined;
function importMask(file: File) {
  busy.value = true;
  message.value = '';
  importing = (async () => {
    const url = URL.createObjectURL(file);
    try {
      const image = new Image();
      image.src = url;
      await image.decode();
      if (image.naturalWidth !== width.value || image.naturalHeight !== height.value) {
        throw new Error('Размер PNG должен совпадать с исходником.');
      }
      base = maskLayer(image, true);
      strokes.length = 0;
      cropTools.history.forgetMask();
      redraw();
      visible.value = true;
      autosave.schedule();
    } catch (e) {
      notify(e instanceof Error ? e.message : 'Не удалось прочитать PNG.', 'error');
    } finally {
      busy.value = false;
      uploadGeneration.value++;
      URL.revokeObjectURL(url);
    }
  })();
}
async function save() {
  if (!validMargin.value) {
    throw new Error('Укажите защитный запас от 0 до 0,5.');
  }
  if (conflictVersion.value) {
    throw new Error('Сохранённая маска изменилась. Ваши правки ещё не сохранены.');
  }
  const expected = snapshot.expected(version.value);
  const data = new FormData();
  data.set('margin', String(margin.value));
  data.set('confirmed', '1');
  const png = await drawingPng();
  if (!png && !active.value) {
    setProtection(null);
    return;
  }
  if (png) {
    data.set('mask', png, 'protection.png');
  } else {
    data.set('clear', '1');
  }
  try {
    const saved = await writeProtection(props.asset, data, {
      version: expected,
      maskId: active.value,
    });
    version.value = snapshot.committed(saved.version - 1, saved.version);
    active.value = saved.mask?.id ?? null;
    setProtection(saved.mask);
  } catch (e) {
    if (e instanceof MaskChanged) {
      conflictVersion.value = e.version;
      throw new Error('Сохранённая маска изменилась. Ваши правки ещё не сохранены.', { cause: e });
    }
    throw e;
  }
  emit('saved');
}
let installing: Promise<void> | undefined;
const personCount = ref<InstanceType<typeof FramePersonCount>>();
const automatic = useCharacterMask(
  props.asset,
  () => !!active.value || autosave.pending.value || pointer.value !== null || busy.value,
  (proposal, signal) => {
    installing = installProposal(proposal, signal);
    return installing;
  },
  (count) => {
    void personCount.value?.detected(count);
  },
);
const { phase: autoPhase, detection, message: autoMessage } = automatic;
const autoNeedsChoice = computed(
  () => autoPhase.value === 'choose' || autoPhase.value === 'replace',
);
const autoDisabled = computed(
  () =>
    !ready.value ||
    busy.value ||
    pointer.value !== null ||
    !!conflictVersion.value ||
    !validMargin.value,
);
watch(
  () => props.tabActive,
  (shown) => {
    if (shown === false && autoPhase.value !== 'apply') {
      automatic.dismiss();
    }
  },
);
async function installProposal(proposal: MaskProposal, signal: AbortSignal) {
  busy.value = true;
  try {
    if (!(await autosave.flush())) {
      throw new Error('Сначала повторите сохранение текущих правок маски.');
    }
    const file = await maskFile(proposal, signal);
    const image = await createImageBitmap(file);
    let layer: HTMLCanvasElement;
    try {
      if (image.width !== width.value || image.height !== height.value) {
        throw new Error('Размер автомаски не совпадает с исходником.');
      }
      layer = maskLayer(image, true);
    } finally {
      image.close();
    }
    signal.throwIfAborted();
    const saved = await snapshot.serialize(async () => {
      const expected = snapshot.expected(version.value);
      signal.throwIfAborted();
      const result = await saveMaskProposal(
        props.asset,
        proposal,
        file,
        { version: expected, maskId: active.value },
        margin.value,
      );
      version.value = snapshot.committed(result.version - 1, result.version);
      return result.mask;
    });
    active.value = saved.id;
    setProtection(saved);
    base = layer;
    strokes.length = 0;
    cropTools.history.forgetMask();
    redraw();
    visible.value = true;
    message.value = '';
    emit('saved');
  } finally {
    busy.value = false;
    installing = undefined;
  }
}
async function flush() {
  if (autoPhase.value !== 'apply') {
    automatic.dismiss();
  }
  return flushMask();
}
async function removalSelection() {
  if (!(await flushMask())) {
    throw new Error('Не удалось сохранить маску. Проверьте её перед удалением персонажа.');
  }
  if (!active.value) {
    throw new Error('Выделите персонажа кистью или автомаской.');
  }
  return { mask_revision_id: active.value, normalized_id: normalizedId.value };
}
async function flushMask() {
  // An accepted proposal may already be saving when the user closes the editor.
  if (installing) {
    try {
      await installing;
    } catch {
      return false;
    }
  }
  await importing;
  endStroke();
  return autosave.flush();
}
function retryMask() {
  if (conflictVersion.value) {
    version.value = conflictVersion.value;
    conflictVersion.value = 0;
  }
  return flush();
}
async function approveForPreparation() {
  if (!ready.value || busy.value) {
    return;
  }
  autosave.schedule();
  return flush();
}
defineExpose({ readMaskBounds, flush, approveForPreparation });
</script>
<template>
  <FrameWorkspace
    @keydown="
      !busy &&
      pointer === null &&
      !cropTools.editingCrop.value &&
      cropTools.history.shortcut($event)
    "
    :in-studio="inStudio"
    :compact-inspector="inStudio"
    title="Маска"
    :icon="Layers3"
    inspector-label="Подпись и настройки"
  >
    <template #preview="{ toggleInspector, inspectorOpen }">
      <Teleport
        defer
        to="#live-toasts"
      >
        <AppToast
          v-if="autoMessage"
          :text="autoMessage"
          :kind="autoNeedsChoice ? 'info' : 'progress'"
          persistent
        >
          <template
            v-if="autoNeedsChoice"
            #actions
          >
            <template v-if="autoPhase === 'choose' && detection">
              <button
                v-for="(_, i) in detection.boxes"
                :key="i"
                type="button"
                class="secondary"
                @click="automatic.choose(i)"
              >
                Фигура {{ i + 1 }}
              </button>
            </template>
            <button
              v-if="autoPhase === 'replace'"
              type="button"
              class="secondary"
              :disabled="autoDisabled"
              @click="automatic.apply"
            >
              Заменить маску
            </button>
            <button
              type="button"
              class="text-btn"
              @click="automatic.dismiss"
            >
              {{ autoPhase === 'replace' ? 'Оставить текущую' : 'Отмена' }}
            </button>
          </template>
        </AppToast>
      </Teleport>
      <MaskWorksurface
        v-model:tool="tool"
        :visible="visible"
        @update:visible="chooseMaskVisibility"
        v-model:diameter="diameter"
        :asset="asset"
        :src="normalized"
        :fallback-src="inStudio && !busy && !ready ? '/api/media/' + asset : undefined"
        :width="width"
        :height="height"
        :ready="ready"
        :busy="busy"
        :drawing="pointer !== null"
        :message="message"
        @stroke-start="down"
      >
        <template #person-count>
          <FramePersonCount
            ref="personCount"
            :asset="asset"
            :active="tabActive"
          />
        </template>
        <template #scene-removal>
          <SceneRemovalButton
            :src="normalized"
            :asset="asset"
            :selection="removalSelection"
            :collection="collection"
            :name="name"
            :unavailable="!ready || busy || pointer !== null || autoPhase !== 'idle'"
          />
        </template>
        <template #options>
          <MaskOptionButton
            :icon="ScanFace"
            label="Автомаска персонажа"
            hint="Если число найденных фигур отличается, автомаска предложит заменить его. Выберите фигуру для маски."
            :unavailable="autoDisabled || autoPhase !== 'idle'"
            @click="automatic.start"
          />
          <FitMaskButton
            dark
            label="Подогнать рамку под маску"
            :unavailable="!ready || busy || pointer !== null"
            @click="fitToMask(readMaskBounds)"
          />
          <MaskOutpaintButton
            :active="tabActive"
            :flush-mask="flushMask"
            :start="startOutpaint"
          />
          <MaskOptionButton
            v-if="inStudio && !inspectorTarget"
            :icon="Settings2"
            label="Параметры маски"
            hint="Защитный запас и загрузка PNG"
            :pressed="inspectorOpen"
            @click="toggleInspector"
          />
        </template>
        <canvas
          v-show="visible"
          ref="canvas"
          tabindex="-1"
          :width="width"
          :height="height"
          aria-label="Слой защитной маски"
          @pointerdown="down"
          @pointermove="move"
          @pointerup="finish"
          @pointercancel="finish"
          @lostpointercapture="finish"
        />
        <FrameCropOverlay
          v-if="showGuide && guide && crop"
          :source="crop.source"
          :target="crop.target"
          :multiple="cropTools.profile.value?.dimension_multiple ?? 1"
          :rect="guide"
          movable
          @move="cropTools.update($event)"
          @edit-start="cropTools.beginCropEdit"
          @edit-end="cropTools.endCropEdit"
        />
        <FigureBoxes
          v-if="autoPhase === 'choose' && detection"
          :figures="detection.boxes"
          @select="automatic.choose"
        />
      </MaskWorksurface>
      <FrameSaveError
        :message="autosave.error.value"
        field="маску"
        :conflict="!!conflictVersion"
        @retry="retryMask"
      />
      <FrameSaveError
        :message="cropTools.persistence.error.value"
        field="рамку"
        :conflict="cropTools.conflictVersion.value !== undefined"
        @retry="cropTools.keepCrop"
      />
    </template>
    <Teleport
      :to="inspectorTarget ?? 'body'"
      :disabled="!inspectorTarget"
    >
      <slot name="sidebar-start" />
      <fieldset
        :disabled="!ready || busy"
        class="mask-tools"
      >
        <details class="margin-settings">
          <summary>Защитный запас</summary>
          <ContextHint title="Как выбрать запас?"
            >Запас задаётся долей короткой стороны. Значение 0,02 добавляет 2% по краям защищённой
            области при расчёте кадрирования.</ContextHint
          >
          <label class="field"
            >Запас от короткой стороны<input
              v-model.number="margin"
              type="number"
              step=".001"
              min="0"
              max=".5"
              required
              @input="message = ''"
          /></label>
        </details>
      </fieldset>
      <button
        v-if="!busy && !ready"
        class="secondary"
        @click="initialize"
      >
        Повторить загрузку
      </button>
      <MaskImport
        :key="uploadGeneration"
        :disabled="!ready || busy || !!conflictVersion || !validMargin"
        @import="importMask"
      />
    </Teleport>
  </FrameWorkspace>
</template>
<style scoped>
.mask-tools {
  min-width: 0;
}
.margin-settings {
  border-block: 1px solid var(--line);
  padding-block: 12px;
  margin: 15px 0;
}
</style>
