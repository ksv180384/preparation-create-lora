<script setup lang="ts">
import { computed, ref, useId, useTemplateRef, watch, type Component } from 'vue';
import { useRoute } from 'vue-router';
import InspectorToggle from './InspectorToggle.vue';
import { Maximize, Minimize } from 'lucide-vue-next';
import { useFrameFullscreen } from './useFrameFullscreen';

const props = defineProps<{
  title: string;
  icon: Component;
  inspectorLabel: string;
  inspectorHint?: string;
  inStudio?: boolean;
  compactInspector?: boolean;
}>();
const workspace = useTemplateRef('workspace');
const dialog = useTemplateRef('dialog');
const toggleButton = useTemplateRef('toggleButton');
const dialogId = useId();
const inspectorId = useId();
const { expanded, inDialog, pending, toggle, closeDialog } = useFrameFullscreen(
  workspace,
  dialog,
  toggleButton,
);
const route = useRoute();
watch(
  () => route.fullPath,
  () => {
    if (expanded.value && !pending.value) {
      void toggle();
    }
  },
);
const showInspector = ref(false);
const inspectorVisible = computed(
  () => (props.inStudio ? !props.compactInspector : !expanded.value) || showInspector.value,
);
watch(expanded, () => {
  showInspector.value = false;
});
function keyboard(event: KeyboardEvent) {
  if (!expanded.value) {
    return;
  }
  if (event.key === 'Escape') {
    event.preventDefault();
    event.stopPropagation();
    void toggle();
  } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
    event.stopPropagation();
  }
}
</script>
<template>
  <div class="frame-host">
    <dialog
      ref="dialog"
      :id="dialogId"
      class="frame-dialog"
      :aria-label="title"
      @close="closeDialog"
    ></dialog>
    <Teleport
      defer
      :to="'#' + dialogId"
      :disabled="!inDialog"
    >
      <div
        ref="workspace"
        class="frame-workspace"
        :class="{
          expanded: expanded || inStudio,
          'with-inspector':
            (inStudio && (!compactInspector || showInspector)) || (expanded && showInspector),
          studio: inStudio,
        }"
        @keydown="keyboard"
      >
        <div class="frame-surface panel">
          <header
            v-if="!inStudio || !compactInspector"
            class="surface-heading"
          >
            <strong
              ><component
                :is="icon"
                :size="17"
                aria-hidden="true"
              />{{ title }}</strong
            >
            <div class="surface-actions">
              <slot name="info" />
              <InspectorToggle
                v-if="expanded"
                :label="inspectorLabel"
                :hint="inspectorHint"
                :controls="inspectorId"
                :open="showInspector"
                @click="showInspector = !showInspector"
              />
              <button
                v-if="!inStudio"
                ref="toggleButton"
                type="button"
                class="heading-button fullscreen-toggle"
                :aria-disabled="pending"
                :title="expanded ? 'Выйти из полного экрана (Esc)' : 'На весь экран'"
                @click="toggle"
              >
                <component
                  :is="expanded ? Minimize : Maximize"
                  :size="16"
                  aria-hidden="true"
                />{{ expanded ? 'Свернуть' : 'На весь экран' }}
              </button>
            </div>
          </header>
          <slot
            name="preview"
            :toggle-inspector="() => (showInspector = !showInspector)"
            :inspector-open="showInspector"
          />
        </div>
        <Transition name="inspector">
          <div
            v-show="inspectorVisible"
            :inert="!inspectorVisible"
            :id="inspectorId"
            class="frame-inspector panel panel-body"
          >
            <slot />
          </div>
        </Transition>
      </div>
    </Teleport>
  </div>
</template>
<style scoped>
.frame-workspace {
  display: grid;
  grid-template-columns: minmax(0, 1.65fr) minmax(270px, 1fr);
  align-items: start;
  gap: 18px;
}
.frame-surface,
.frame-inspector {
  min-width: 0;
  border-radius: 14px;
}
.frame-surface {
  overflow: hidden;
}
.frame-inspector :deep(h2) {
  font-size: 1.18rem;
}
.frame-inspector :deep(.instruction) {
  margin: 6px 0 17px;
  color: var(--muted);
  font-size: 0.9rem;
  line-height: 1.55;
}
.frame-inspector :deep(.field) {
  margin-block: 14px;
}
.frame-inspector :deep([role='status']:not(:empty)) {
  margin-top: 10px;
  font-size: 0.88rem;
}
@media (max-width: 1000px) {
  .frame-workspace {
    grid-template-columns: minmax(0, 1.3fr) minmax(245px, 1fr);
    gap: 12px;
  }
}
@media (max-width: 720px) {
  .frame-workspace {
    grid-template-columns: minmax(0, 1fr);
  }
}

.surface-heading,
.surface-heading strong,
.surface-actions,
.heading-button {
  display: flex;
  align-items: center;
  gap: 7px;
}
.surface-heading {
  justify-content: space-between;
  flex-wrap: wrap;
  padding: 9px 13px;
  background: #fff;
}
.surface-heading strong {
  font-size: 0.91rem;
}
.surface-actions {
  flex-wrap: wrap;
  gap: 8px 12px;
  font-size: 0.81rem;
  color: var(--muted);
}
.heading-button {
  min-height: 32px;
  padding: 4px 9px;
  border: 1px solid var(--line);
  border-radius: 7px;
  font-size: 0.8rem;
  font-weight: 600;
  background: white;
  color: #534463;
}
.heading-button:hover,
.heading-button[aria-expanded='true'] {
  background: var(--pale);
  border-color: #bba6cd;
}
.frame-dialog {
  position: fixed;
  inset: 0;
  margin: 0;
  padding: 0;
  width: 100%;
  height: 100%;
  max-width: none;
  max-height: none;
  border: 0;
}
.frame-dialog::backdrop {
  background: #24222b;
}
.frame-workspace.expanded {
  --inspector-width: clamp(245px, 27vw, 350px);
  width: 100%;
  height: 100%;
  min-height: 0;
  grid-template-columns: minmax(0, 1fr) 0px;
  grid-template-rows: minmax(0, 1fr);
  align-items: stretch;
  gap: 0;
  background: #24222b;
  overflow: hidden;
  transition:
    grid-template-columns 160ms ease-out,
    grid-template-rows 160ms ease-out;
}
.expanded.with-inspector {
  grid-template-columns: minmax(0, 1fr) var(--inspector-width);
}
.expanded > .frame-surface {
  display: flex;
  flex-direction: column;
  min-height: 0;
  border: 0;
  border-radius: 0;
}
.expanded .surface-heading {
  flex: none;
}
.expanded :deep(.work-area),
.expanded :deep(.viewer) {
  flex: 1;
  min-height: 0;
  height: auto;
}
.expanded :deep(.work-area) {
  grid-template-rows: minmax(0, 1fr);
}
.expanded :deep(.mask-viewport) {
  height: 100%;
  min-height: 0;
}
.expanded :deep(.palette) {
  overflow-y: auto;
}
.expanded > .frame-inspector {
  width: var(--inspector-width);
  border: 0;
  border-radius: 0;
  min-height: 0;
  overflow: auto;
  overscroll-behavior: contain;
}
.expanded .inspector-enter-active,
.expanded .inspector-leave-active {
  transition: opacity 140ms ease-out;
}
.inspector-enter-from,
.inspector-leave-to {
  opacity: 0;
}
@media (max-width: 720px) and (orientation: portrait) {
  .frame-workspace.expanded {
    grid-template-columns: minmax(0, 1fr);
    grid-template-rows: minmax(0, 1fr) 0px;
  }
  .expanded > .frame-inspector {
    width: 100%;
  }
  .expanded.with-inspector {
    grid-template-columns: minmax(0, 1fr);
    grid-template-rows: minmax(0, 1fr) min(36dvh, 340px);
  }
  .surface-heading {
    padding: 8px 10px;
  }
}
@media (prefers-reduced-motion: reduce) {
  .frame-workspace.expanded,
  .expanded .inspector-enter-active,
  .expanded .inspector-leave-active {
    transition: none;
  }
}
@media (max-height: 450px) {
  .expanded :deep(.work-foot) {
    display: none;
  }
}
.studio.frame-workspace {
  height: 100%;
  min-height: 340px;
}
@media (max-width: 720px) and (orientation: portrait) {
  .studio.with-inspector {
    height: auto;
    grid-template-rows: minmax(330px, 58dvh) auto;
  }
  .studio > .frame-inspector {
    overflow: visible;
  }
}
</style>
