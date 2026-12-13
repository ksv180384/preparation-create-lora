<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';
import { X } from 'lucide-vue-next';
import type { Asset } from '../api/images';
import { onBeforeRouteLeave } from 'vue-router';
import GalleryFrameTools from './GalleryFrameTools.vue';
import DraftComposer from './DraftComposer.vue';
defineProps<{ collection: string }>();
const emit = defineEmits<{
  closed: [id: string, saved: { frame_crop?: Asset['frame_crop']; frame_crop_version: number }];
}>();
const editor = useTemplateRef('editor');
const closing = ref(false);
onBeforeRouteLeave(async () => !dialog.value?.open || (await close()));
const dialog = useTemplateRef('dialog');
const surface = useTemplateRef('surface');
const asset = ref<Asset | null>(null);
const closeButton = useTemplateRef('closeButton');
let trigger: HTMLElement | null = null;
let native = false;
function open(image: Asset) {
  trigger = document.activeElement instanceof HTMLElement ? document.activeElement : null;
  asset.value = image;
  dialog.value?.showModal();
  void nextTick(() => closeButton.value?.focus({ preventScroll: true }));
  if (document.fullscreenEnabled && !document.fullscreenElement) {
    void surface.value?.requestFullscreen().catch(() => {
      /* The dialog already covers the viewport. */
    });
  }
}
function finishClose() {
  if (!dialog.value?.open) {
    return;
  }
  if (asset.value && editor.value) {
    emit('closed', asset.value.id, editor.value.savedCrop());
  }
  dialog.value.close();
  asset.value = null;
  trigger?.focus({ preventScroll: true });
  trigger = null;
}
async function close() {
  if (closing.value) {
    return false;
  }
  closing.value = true;
  try {
    if ((await editor.value?.flush()) === false) {
      return false;
    }
    if (surface.value && document.fullscreenElement === surface.value) {
      await document.exitFullscreen().catch(() => {});
    }
    finishClose();
    return true;
  } finally {
    closing.value = false;
  }
}
function fullscreenChanged() {
  if (document.fullscreenElement === surface.value) {
    native = true;
    if (!dialog.value?.open) {
      void document.exitFullscreen().catch(() => {});
    }
  } else if (native) {
    native = false;
    if (!closing.value) {
      void close();
    }
  }
}
onMounted(() => document.addEventListener('fullscreenchange', fullscreenChanged));
onBeforeUnmount(() => {
  document.removeEventListener('fullscreenchange', fullscreenChanged);
  finishClose();
});
defineExpose({ open });
</script>
<template>
  <dialog
    ref="dialog"
    class="lightbox"
    aria-labelledby="gallery-preview-name"
    @cancel.prevent="close"
    @keydown.esc.prevent.stop="close"
  >
    <div
      ref="surface"
      class="lightbox-surface"
      :inert="closing"
    >
      <template v-if="asset">
        <header>
          <div class="frame-name">
            <strong id="gallery-preview-name">{{ asset.original_name }}</strong
            ><small
              >{{ asset.normalized_width || asset.width }} ×
              {{ asset.normalized_height || asset.height }}</small
            >
          </div>
          <div class="membership-control">
            <DraftComposer
              :key="asset.id"
              :collection="collection"
              :frame="{
                id: asset.id,
                artifact: editor?.resultArtifact,
                flush: async () => (await editor?.flushForSet()) ?? false,
              }"
              @included="editor?.refreshSets()"
            />
          </div>
          <span
            v-if="closing"
            class="closing-note"
            role="status"
            >Сохраняем изменения…</span
          >
          <button
            type="button"
            class="close-preview"
            aria-label="Закрыть рабочее окно"
            title="Закрыть (Esc)"
            ref="closeButton"
            :disabled="closing"
            @click="close"
          >
            <X :size="21" />
          </button>
        </header>
        <GalleryFrameTools
          ref="editor"
          :key="asset.id"
          :asset="asset"
          :collection="collection"
        />
      </template>
    </div>
  </dialog>
</template>
<style scoped>
.lightbox {
  position: fixed;
  inset: 0;
  width: 100%;
  height: 100%;
  max-width: none;
  max-height: none;
  margin: 0;
  padding: 0;
  border: 0;
  background: #201e26;
  color: white;
  overflow: hidden;
}
.lightbox::backdrop {
  background: #201e26;
}
.lightbox-surface {
  display: flex;
  flex-direction: column;
  height: 100%;
  width: 100%;
  background: #201e26;
}
header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 8px 16px;
  background: #302c38;
}
.closing-note {
  margin-left: auto;
  color: #e4daef;
  font-size: 0.8rem;
}
.frame-name,
.membership-control {
  min-width: 0;
  display: grid;
  gap: 2px;
}
.membership-control {
  margin-left: auto;
  justify-items: end;
}
.membership-control :deep(.membership-notice) {
  text-align: right;
  color: #cbe8d6;
}
strong {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
small {
  color: #d8d0df;
}
.close-preview {
  display: grid;
  place-items: center;
  flex: none;
  width: 38px;
  height: 38px;
  border-radius: 8px;
  color: white;
  background: #4b4556;
}
</style>
