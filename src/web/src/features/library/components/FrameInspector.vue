<script setup lang="ts">
import { useTemplateRef } from 'vue';
import { PanelRightClose, SlidersHorizontal } from 'lucide-vue-next';
import CaptionEditor from './CaptionEditor.vue';
defineProps<{ asset: string; collection: string }>();
const emit = defineEmits<{ close: [] }>();
const caption = useTemplateRef('caption');
defineExpose({ flush: () => caption.value?.flush() });
</script>
<template>
  <aside
    class="frame-sidebar"
    aria-label="Подпись и настройки"
  >
    <header>
      <h2>Панель кадра</h2>
      <button
        class="dismiss"
        type="button"
        aria-label="Скрыть панель кадра"
        title="Скрыть панель кадра"
        @click="emit('close')"
      >
        <PanelRightClose :size="18" />
      </button>
    </header>
    <div class="sidebar-body">
      <CaptionEditor
        ref="caption"
        :asset="asset"
        :collection="collection"
      />
      <section class="mask-section">
        <h3><SlidersHorizontal :size="16" />Настройки маски</h3>
        <slot />
      </section>
    </div>
  </aside>
</template>
<style scoped>
.frame-sidebar {
  min-width: 0;
  min-height: 0;
  display: flex;
  flex-direction: column;
  background: #fff;
  color: var(--ink);
  border-left: 1px solid #d6cfdd;
}
header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 15px;
  border-bottom: 1px solid var(--line);
  background: #faf8fc;
}
header h2 {
  margin: 0;
  font-size: 1.04rem;
}
button.dismiss {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 7px;
  color: #685772;
}
button.dismiss:hover {
  background: #eee7f5;
}
.sidebar-body {
  overflow: auto;
  overscroll-behavior: contain;
  padding: 16px;
  min-height: 0;
}
.mask-section {
  margin-top: 18px;
  border-top: 1px solid var(--line);
  padding-top: 14px;
}
.mask-section h3 {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 0.94rem;
}
.mask-section h3 svg {
  color: #624788;
}
.mask-section :deep(fieldset) {
  border: 0;
  margin: 0;
  padding: 0;
  min-width: 0;
}
.mask-section :deep(details) {
  margin: 0;
  border: 0;
  border-bottom: 1px solid var(--line);
  padding: 10px 0;
  font-size: 0.85rem;
}
.mask-section :deep(summary) {
  cursor: pointer;
  font-weight: 600;
}
</style>
