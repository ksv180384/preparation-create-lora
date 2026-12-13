<script setup lang="ts">
import FramePager from '../components/FramePager.vue';
import DraftComposer from '../components/DraftComposer.vue';
import FrameResult from '../components/FrameResult.vue';
import { ScanEye } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, useTemplateRef } from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import { Crop, ArrowLeft, Image as ImageIcon, Layers3, TextCursorInput } from 'lucide-vue-next';
import PageHeading from '../../../shared/ui/PageHeading.vue';
import CaptionEditor from '../components/CaptionEditor.vue';
import SourceCropEditor from '../components/SourceCropEditor.vue';
import FrameGeometry from '../components/FrameGeometry.vue';
import FramePreview from '../components/FramePreview.vue';
import FrameWorkspace from '../components/FrameWorkspace.vue';
import type { PixelSize } from '../components/cropFrame';
import MaskEditor from '../components/MaskEditor.vue';
import { provideMaskCropTools } from '../components/maskCropTools';
import { provideFrameVersions } from '../components/frameVersions';
import { listImages, type Asset, type Filters } from '../api/images';
import { openSession } from '../../../shared/api/session';

const props = defineProps<{ collection: string; asset: string }>();
provideFrameVersions();
const route = useRoute();
const router = useRouter();
const steps = [
  { id: 'mask', label: 'Защитная маска', icon: Layers3 },
  { id: 'crop', label: 'Размер и обрезка', icon: Crop },
  { id: 'result', label: 'Результат', icon: ScanEye },
] as const;
const mode = computed(() =>
  route.hash === '#caption'
    ? 'caption'
    : (steps.find((entry) => '#' + entry.id === route.hash)?.id ?? 'mask'),
);
const maskRevision = ref(0);
const caption = useTemplateRef('caption');
const captionHost = useTemplateRef('captionHost');
const maskCaptionHost = useTemplateRef('maskCaptionHost');
const captionTarget = computed(() =>
  mode.value === 'mask' && maskCaptionHost.value ? maskCaptionHost.value : captionHost.value,
);
const maskEditor = useTemplateRef('maskEditor');
const geometry = useTemplateRef('geometry');
const sourceSize = ref<PixelSize>();
const { persistence, captionFrame, crop, saveForProcessing } = provideMaskCropTools(
  props.asset,
  props.collection,
  typeof route.query.draft === 'string' ? route.query.draft : undefined,
);
function selectMode(id: string) {
  void router.replace({ path: route.path, query: route.query, hash: '#' + id });
}

const name = ref('');
const rows = ref<Asset[]>([]);
const cursor = ref<string | null>(null);
const loading = ref(true);
const error = ref('');
const maskDirty = ref(false);
const index = computed(() => rows.value.findIndex((row) => row.id === props.asset));
const current = computed(() => rows.value[index.value]);
const preparedPreview = computed(
  () => mode.value === 'caption' && captionFrame.value?.frame_artifact_id,
);
const title = computed(() => name.value || current.value?.original_name || 'Редактор кадра');
const total = ref(0);
const { draft, item, ...galleryQuery } = route.query;
const fromDraft = typeof draft === 'string' && typeof item === 'string';
const filters = Object.fromEntries(
  ['q', 'sort', 'processing', 'caption'].map((key) => [key, String(galleryQuery[key] ?? '')]),
) as Filters;
async function page() {
  const result = await listImages(props.collection, filters, cursor.value ?? undefined);
  rows.value.push(...result.data);
  cursor.value = result.meta.next_cursor;
  total.value = result.meta.total;
}
async function confirmLeave() {
  const [maskOk, cropOk] = await Promise.all([maskEditor.value?.flush(), persistence.flush()]);
  if (maskOk === false || !cropOk) {
    selectMode('mask');
    return false;
  }
  if ((await caption.value?.flush()) === false) {
    selectMode('caption');
    return false;
  }
  return true;
}
async function flushForSet() {
  if ((await maskEditor.value?.flush()) === false || !(await saveForProcessing())) {
    selectMode('mask');
    return false;
  }
  if ((await caption.value?.flush()) === false) {
    selectMode('caption');
    return false;
  }
  return true;
}
onBeforeRouteLeave(confirmLeave);
onBeforeRouteUpdate((to, from) => to.path === from.path || confirmLeave());
async function next(offset: number) {
  if (loading.value || index.value < 0) {
    return;
  }
  loading.value = true;
  try {
    if (index.value + offset >= rows.value.length && cursor.value) {
      await page();
    }
    const target = rows.value[index.value + offset];
    if (target) {
      await router.push({
        name: 'viewer',
        params: { collection: props.collection, asset: target.id },
        query: galleryQuery,
        hash: route.hash,
      });
    }
  } catch {
    error.value = 'Не удалось загрузить следующий кадр.';
  } finally {
    loading.value = false;
  }
}
function navigateWithKey(event: KeyboardEvent) {
  if (
    event.defaultPrevented ||
    event.isComposing ||
    event.repeat ||
    event.ctrlKey ||
    event.altKey ||
    event.metaKey ||
    event.shiftKey ||
    (event.target instanceof Element &&
      event.target.closest(
        'input,textarea,select,button,summary,[contenteditable]:not([contenteditable=false]),[role=dialog],canvas',
      ))
  ) {
    return;
  }
  if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
    event.preventDefault();
    void next(event.key === 'ArrowLeft' ? -1 : 1);
  }
}
onMounted(async () => {
  window.addEventListener('keydown', navigateWithKey);
  try {
    await openSession();
    do {
      await page();
    } while (index.value < 0 && cursor.value);
  } catch {
    error.value = 'Не удалось загрузить список кадров.';
  } finally {
    loading.value = false;
  }
});
onUnmounted(() => window.removeEventListener('keydown', navigateWithKey));
</script>
<template>
  <section class="frame-editor">
    <PageHeading :title="title"
      ><RouterLink
        v-if="fromDraft"
        class="secondary"
        :to="{ name: 'drafts', params: { collection }, query: { draft, item } }"
        ><ArrowLeft :size="16" />К кадру в наборе</RouterLink
      >
      <RouterLink
        v-else
        class="secondary"
        :to="{ name: 'gallery', params: { collection }, query: galleryQuery }"
        ><ArrowLeft :size="16" />В галерею</RouterLink
      >
    </PageHeading>
    <nav
      class="step-nav"
      aria-label="Подготовка одного кадра"
    >
      <button
        v-for="(step, i) in steps"
        :key="step.id"
        type="button"
        :aria-current="mode === step.id ? 'step' : undefined"
        @click="selectMode(step.id)"
      >
        <span>{{ i + 1 }}</span
        ><component
          :is="step.icon"
          :size="17"
          aria-hidden="true"
        />{{ step.label }}
      </button>
    </nav>
    <div class="frame-navigation">
      <button
        type="button"
        class="secondary"
        :aria-pressed="mode === 'caption'"
        @click="selectMode('caption')"
      >
        <TextCursorInput
          :size="17"
          aria-hidden="true"
        />Подпись
      </button>
      <div class="membership-control">
        <DraftComposer
          :key="asset"
          :collection="collection"
          :frame="{
            id: asset,
            draft: typeof draft === 'string' ? draft : undefined,
            artifact: geometry?.frameResult.artifact,
            flush: flushForSet,
          }"
          @included="geometry?.refreshResult()"
        />
      </div>
      <FramePager
        :index="index"
        :total="total"
        :can-previous="!loading && index > 0"
        :can-next="!loading && index >= 0 && (!!cursor || index < rows.length - 1)"
        @move="next"
      />
    </div>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <FrameResult
      v-if="mode === 'result'"
      :name="title"
      :result="geometry?.frameResult"
      :apply="geometry?.applyResult"
      :approve-mask="() => maskEditor?.approveForPreparation()"
      @choose="geometry?.chooseResult($event)"
      @refresh="geometry?.refreshResult()"
      @mask="selectMode('mask')"
    />
    <SourceCropEditor
      v-show="mode === 'crop'"
      :asset="asset"
      :read-mask-bounds="() => maskEditor?.readMaskBounds() ?? null"
    />
    <FrameGeometry
      v-if="sourceSize"
      :flush-mask="() => maskEditor?.flush()"
      ref="geometry"
      :approve-mask="() => maskEditor?.approveForPreparation()"
      @crop="selectMode('crop')"
      :mask-dirty="maskDirty"
      :mask-revision="maskRevision"
      :asset="asset"
      :collection="collection"
      :draft="typeof draft === 'string' ? draft : undefined"
      :item="typeof item === 'string' ? item : undefined"
      @mask="selectMode('mask')"
    />

    <FrameWorkspace
      v-show="mode === 'caption'"
      :title="preparedPreview ? 'Готовый кадр' : 'Оригинал'"
      :icon="ImageIcon"
      inspector-label="Подпись"
      inspector-hint="Открыть панель редактирования подписи."
    >
      <template #info
        ><small v-if="preparedPreview && crop">{{ crop.target.join(' × ') }} пикс.</small>
        <small v-else-if="current?.width && current?.height"
          >{{ current.width }} × {{ current.height }} пикс.</small
        ></template
      >
      <template #preview
        ><FramePreview
          :key="preparedPreview || asset"
          :asset="preparedPreview || (current || name ? asset : '')"
          :loading="loading"
          :name="title"
      /></template>
      <div ref="captionHost" />
    </FrameWorkspace>
    <MaskEditor
      ref="maskEditor"
      :collection="collection"
      :name="name || current?.original_name || ''"
      :start-outpaint="() => geometry?.startOutpaint()"
      @dimensions="sourceSize = $event"
      @saved="maskRevision++"
      :tab-active="mode === 'mask'"
      v-show="mode === 'mask'"
      :asset="asset"
      @dirty="maskDirty = $event"
      ><template #sidebar-start><div ref="maskCaptionHost" /></template
    ></MaskEditor>
    <Teleport
      v-if="captionTarget"
      :to="captionTarget"
      ><CaptionEditor
        ref="caption"
        :asset="asset"
        :collection="collection"
        @loaded="name = $event"
    /></Teleport>
  </section>
</template>
<style scoped>
.step-nav {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  border: 1px solid var(--line);
  border-radius: 12px;
  background: white;
  padding: 5px;
  margin-bottom: 12px;
  gap: 4px;
}
.step-nav button {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  min-height: 44px;
  padding: 8px;
  color: var(--muted);
  font-weight: 620;
  border-radius: 8px;
}
.step-nav button[aria-current] {
  background: var(--pale);
  color: #583580;
}
.step-nav span {
  display: grid;
  place-items: center;
  min-width: 23px;
  height: 23px;
  border: 1px solid var(--line);
  border-radius: 50%;
  font-size: 0.77rem;
}
.step-nav button[aria-current] span {
  background: #67428b;
  color: white;
  border-color: #67428b;
}
@media (max-width: 600px) {
  .step-nav button {
    flex-wrap: wrap;
    font-size: 0.81rem;
    gap: 5px;
  }
  .step-nav svg {
    display: none;
  }
}
.frame-navigation {
  display: flex;
  align-items: center;
  gap: 8px;
}
.frame-navigation {
  flex-wrap: wrap;
  justify-content: space-between;
  margin-bottom: 16px;
}
.membership-control {
  display: grid;
  justify-items: start;
  gap: 3px;
  margin-inline-start: auto;
}
.frame-navigation button[aria-pressed='true'] {
  background: var(--pale);
  color: #623d94;
  box-shadow: 0 1px 5px #34253d22;
}
@media (max-width: 520px) {
  .frame-pager {
    margin-left: auto;
  }
}
</style>
