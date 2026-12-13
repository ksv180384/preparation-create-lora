<script setup lang="ts">
import { onBeforeUnmount, onMounted, useId, useTemplateRef } from 'vue';
import { SquarePen, X } from 'lucide-vue-next';
import FramePager from './FramePager.vue';

defineProps<{ name: string; index: number; total: number; busy: boolean }>();
const emit = defineEmits<{ close: []; move: [direction: -1 | 1] }>();
const dialog = useTemplateRef('dialog');
const titleId = useId();
onMounted(() => {
  dialog.value?.showModal();
  dialog.value
    ?.querySelector<HTMLElement>('[role="tab"][aria-selected="true"]')
    ?.focus({ preventScroll: true });
});
onBeforeUnmount(() => dialog.value?.close());
</script>
<template>
  <dialog
    ref="dialog"
    class="frame-editor"
    :aria-labelledby="titleId"
    @cancel.prevent="emit('close')"
  >
    <div class="shell">
      <header class="editor-head">
        <span class="editor-icon"
          ><SquarePen
            :size="21"
            aria-hidden="true"
        /></span>
        <div class="title">
          <span>Редактор кадра</span>
          <h2
            :id="titleId"
            :title="name"
          >
            {{ name }}
          </h2>
        </div>
        <FramePager
          :index="index"
          :total="total"
          :can-previous="!busy && index > 0"
          :can-next="!busy && index + 1 < total"
          @move="emit('move', $event)"
        />
        <button
          type="button"
          class="close-editor"
          aria-label="Закрыть редактор"
          title="Закрыть редактор"
          :disabled="busy"
          @click="emit('close')"
        >
          <X :size="19" />
        </button>
      </header>
      <slot />
    </div>
  </dialog>
</template>
<style scoped>
.frame-editor {
  width: min(1040px, calc(100vw - 32px));
  max-width: none;
  max-height: calc(100dvh - 32px);
  margin: auto;
  padding: 0;
  overflow: hidden;
  color: var(--ink);
  background: white;
  border: 1px solid var(--line);
  border-radius: 16px;
  box-shadow: 0 24px 80px #23172f50;
}
.frame-editor::backdrop {
  background: #251e31a3;
}
.shell {
  display: flex;
  flex-direction: column;
  height: min(580px, calc(100dvh - 36px));
}
.editor-head {
  display: flex;
  gap: 10px;
  align-items: center;
  padding: 16px 20px 10px;
}
.title {
  min-width: 0;
  flex: 1;
}
.title span {
  color: var(--muted);
  font-size: 0.77rem;
}
.title h2 {
  margin: 0;
  font-size: 1.16rem;
  line-height: 1.32;
  overflow-wrap: anywhere;
}
.editor-icon,
.close-editor {
  display: grid;
  place-items: center;
  flex: none;
  border-radius: 9px;
}
.editor-icon {
  width: 40px;
  height: 40px;
  background: var(--pale);
  color: #694487;
}
.close-editor {
  width: 34px;
  height: 34px;
  color: var(--muted);
}
.close-editor:hover {
  background: #f3eff6;
}
@media (max-width: 670px) {
  .frame-editor {
    width: calc(100% - 12px);
    max-height: calc(100dvh - 12px);
    border-radius: 12px;
  }
  .shell {
    height: calc(100dvh - 16px);
  }
  .editor-head {
    padding: 9px 12px 5px;
    gap: 6px;
  }
  .editor-icon {
    width: 32px;
    height: 32px;
  }
}
@media (max-width: 480px) {
  .title h2 {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .editor-head {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
  }
  .frame-pager {
    grid-row: 2;
    grid-column: 2;
    justify-self: start;
  }
  .close-editor {
    grid-column: 3;
    grid-row: 1;
  }
}
</style>
