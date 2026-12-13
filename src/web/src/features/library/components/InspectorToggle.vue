<script setup lang="ts">
import { PanelRightClose, PanelRightOpen } from 'lucide-vue-next';
import { useId, useTemplateRef } from 'vue';
import AppTooltip from '../../../shared/ui/AppTooltip.vue';

const props = withDefaults(
  defineProps<{ open: boolean; controls: string; label?: string; hint?: string }>(),
  {
    label: 'Подпись и настройки',
    hint: 'Открыть боковую панель, чтобы изменить подпись кадра и параметры маски.',
  },
);
const button = useTemplateRef('button');
const descriptionId = useId();
defineExpose({ focus: () => button.value?.focus() });
</script>
<template>
  <button
    ref="button"
    type="button"
    class="inspector-toggle"
    :aria-label="label"
    :aria-controls="controls"
    :aria-expanded="open"
    :aria-describedby="descriptionId"
  >
    <component
      :is="open ? PanelRightClose : PanelRightOpen"
      :size="18"
      aria-hidden="true"
    />
    <AppTooltip
      :id="descriptionId"
      :anchor="button"
      :title="label"
      :description="open ? 'Скрыть боковую панель и освободить место для кадра.' : props.hint"
    />
  </button>
</template>
<style scoped>
.inspector-toggle {
  display: inline-grid;
  place-items: center;
  width: 36px;
  height: 36px;
  flex: none;
  padding: 0;
  align-self: center;
  border: 1px solid #73677e;
  border-radius: 8px;
  background: #39323f;
  color: #f7f1ff;
}
.inspector-toggle:hover,
.inspector-toggle:focus-visible {
  background: #51455c;
  color: white;
  border-color: #b9a2c9;
}
.inspector-toggle[aria-expanded='true'] {
  background: #e9dbf8;
  color: #4e306b;
  border-color: #d4b8ea;
}
.inspector-toggle[aria-expanded='true']:hover,
.inspector-toggle[aria-expanded='true']:focus-visible {
  background: #dcc7f0;
  color: #402555;
  border-color: #c49ddf;
}
.inspector-toggle:focus-visible {
  outline: 2px solid #bc96e6;
  outline-offset: 2px;
}
</style>
