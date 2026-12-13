<script setup lang="ts">
import FrameResult from './FrameResult.vue';
import { ScanEye } from 'lucide-vue-next';
import { computed, nextTick, ref, useId, useTemplateRef, watch } from 'vue';
import InspectorToggle from './InspectorToggle.vue';
import { Brush, Crop, Image as ImageIcon } from 'lucide-vue-next';
import type { Asset } from '../api/images';
import type { PixelSize } from './cropFrame';
import { provideFrameVersions } from './frameVersions';
import { provideMaskCropTools } from './maskCropTools';
import MaskEditor from './MaskEditor.vue';
import FrameInspector from './FrameInspector.vue';
import SourceCropEditor from './SourceCropEditor.vue';
import FrameGeometry from './FrameGeometry.vue';
import FramePreview from './FramePreview.vue';
const props = defineProps<{ asset: Asset; collection: string }>();
provideFrameVersions();
const { persistence, savedCrop, saveForProcessing } = provideMaskCropTools(
  props.asset.id,
  props.collection,
);
const modes = [
  { id: 'mask', label: 'Маска', icon: Brush },
  { id: 'crop', label: 'Размер и обрезка', icon: Crop },
  { id: 'result', label: 'Результат', icon: ScanEye },
  { id: 'original', label: 'Оригинал', icon: ImageIcon },
] as const;
const modeKey = 'frame-tab:' + props.asset.id;
const mode = ref<(typeof modes)[number]['id']>(
  modes.find((tab) => tab.id === sessionStorage.getItem(modeKey))?.id ?? 'mask',
);
const content = useTemplateRef('content');
const inspector = useTemplateRef('inspector');
const settingsHost = useTemplateRef('settingsHost');
const toggle = useTemplateRef('toggle');
const inspectorId = useId();
const opened = ref(false);
function hideInspector() {
  opened.value = false;
  void nextTick(() => toggle.value?.focus());
}
const maskEditor = useTemplateRef('maskEditor');
const geometry = useTemplateRef('geometry');
watch(
  mode,
  () => {
    content.value?.scrollTo(0, 0);
    sessionStorage.setItem(modeKey, mode.value);
  },
  { flush: 'post' },
);
const maskDirty = ref(false);
const maskRevision = ref(0);
const size = ref<PixelSize>();
async function flush() {
  const [maskOk, cropOk] = await Promise.all([maskEditor.value?.flush(), persistence.flush()]);
  if (maskOk === false || !cropOk) {
    mode.value = 'mask';
    return false;
  }
  if ((await inspector.value?.flush()) === false) {
    opened.value = true;
    return false;
  }
  return true;
}
defineExpose({
  flush,
  savedCrop,
  flushForSet: async () => (await flush()) && saveForProcessing(),
  resultArtifact: computed(() => geometry.value?.frameResult.artifact),
  refreshSets: () => geometry.value?.refreshResult(),
});
</script>
<template>
  <nav
    class="tool-modes"
    aria-label="Работа с кадром"
  >
    <button
      v-for="tab in modes"
      :key="tab.id"
      type="button"
      :aria-pressed="mode === tab.id"
      @click="mode = tab.id"
    >
      <component
        :is="tab.icon"
        :size="16"
        aria-hidden="true"
      />{{ tab.label }}
    </button>
    <InspectorToggle
      ref="toggle"
      class="sidebar-toggle"
      :controls="inspectorId"
      :open="opened"
      @click="opened = !opened"
    />
  </nav>
  <div
    class="frame-layout"
    :class="{ 'sidebar-open': opened }"
  >
    <div
      ref="content"
      class="editor-content"
    >
      <MaskEditor
        ref="maskEditor"
        :collection="collection"
        :name="asset.original_name"
        :start-outpaint="() => geometry?.startOutpaint()"
        :inspector-target="settingsHost"
        :tab-active="mode === 'mask'"
        v-show="mode === 'mask'"
        in-studio
        :asset="asset.id"
        @dimensions="size = $event"
        @saved="maskRevision++"
        @dirty="maskDirty = $event"
      />
      <FrameResult
        v-if="mode === 'result'"
        :name="asset.original_name"
        :result="geometry?.frameResult"
        :apply="geometry?.applyResult"
        :approve-mask="() => maskEditor?.approveForPreparation()"
        @choose="geometry?.chooseResult($event)"
        @refresh="geometry?.refreshResult()"
        @mask="mode = 'mask'"
      />
      <SourceCropEditor
        v-show="mode === 'crop'"
        :asset="asset.id"
        :read-mask-bounds="() => maskEditor?.readMaskBounds() ?? null"
      />
      <FrameGeometry
        v-if="size"
        :flush-mask="() => maskEditor?.flush()"
        ref="geometry"
        :approve-mask="() => maskEditor?.approveForPreparation()"
        @crop="mode = 'crop'"
        :asset="asset.id"
        :collection="collection"
        :mask-dirty="maskDirty"
        :mask-revision="maskRevision"
        @mask="mode = 'mask'"
      />

      <div
        v-if="mode === 'original'"
        class="original-preview"
      >
        <FramePreview
          :asset="asset.id"
          :name="asset.original_name"
          :loading="false"
        />
      </div>
    </div>
    <FrameInspector
      ref="inspector"
      :id="inspectorId"
      :inert="!opened"
      :asset="asset.id"
      :collection="collection"
      @close="hideInspector"
      ><div ref="settingsHost"
    /></FrameInspector>
  </div>
</template>
<style scoped>
.tool-modes {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  padding: 5px 12px;
  background: #302c38;
  border-top: 1px solid #494350;
}
.tool-modes button[aria-pressed] {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  min-height: 36px;
  border-radius: 7px;
  padding: 5px 12px;
  font-size: 0.86rem;
  color: #efeaf5;
  font-weight: 600;
}
.tool-modes button[aria-pressed='true'] {
  background: #eee7fa;
  color: #54347f;
}
.tool-modes button[aria-pressed]:hover:not([aria-pressed='true']) {
  background: #46404f;
}
.frame-layout {
  --sidebar-width: clamp(290px, 26vw, 370px);
  --slide: 160ms cubic-bezier(0.2, 0.75, 0.25, 1);
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr) 0px;
  transition: grid-template-columns var(--slide);
  flex: 1;
  min-height: 0;
  overflow: hidden;
}
.frame-layout.sidebar-open {
  grid-template-columns: minmax(0, 1fr) var(--sidebar-width);
}
.frame-layout .frame-sidebar {
  position: absolute;
  inset: 0 0 0 auto;
  z-index: 5;
  width: var(--sidebar-width);
  transform: translateX(100%);
  visibility: hidden;
  transition:
    transform var(--slide),
    visibility 0s 160ms;
}
.sidebar-open .frame-sidebar {
  transform: translateX(0);
  visibility: visible;
  transition-delay: 0s;
}
.tool-modes .sidebar-toggle {
  margin-inline-start: auto;
}
.editor-content {
  min-width: 0;
  min-height: 0;
  overflow: auto;
  background: #f6f5f8;
  color: var(--ink);
  overscroll-behavior: contain;
}
.editor-content :deep(.frame-host),
.original-preview {
  height: 100%;
}
.original-preview {
  display: flex;
  flex-direction: column;
  min-height: 220px;
  background: white;
}
.original-preview :deep(.viewer) {
  flex: 1;
  min-height: 0;
  height: auto;
}
.editor-content :deep(.crop-step) {
  margin: 12px auto;
  width: calc(100% - 24px);
}
@media (max-width: 720px) and (orientation: portrait) {
  .editor-content :deep(.frame-host) {
    height: auto;
  }
  .tool-modes {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr)) auto;
    padding: 4px 8px;
  }
  .tool-modes .sidebar-toggle {
    grid-column: 3;
    grid-row: 1;
    margin: 0 0 0 3px;
  }
  .frame-layout,
  .frame-layout.sidebar-open {
    grid-template-columns: minmax(0, 1fr);
    --sidebar-width: min(94%, 365px);
  }
  .frame-layout .frame-sidebar {
    box-shadow: -6px 0 20px #211a302f;
  }
  .tool-modes button[aria-pressed] {
    padding: 4px;
    font-size: 0.81rem;
  }
  .editor-content :deep(.crop-step) {
    margin: 0;
    width: 100%;
  }
}
@media (prefers-reduced-motion: reduce) {
  .frame-layout,
  .frame-layout .frame-sidebar {
    transition: none;
  }
}
</style>
