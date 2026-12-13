<script setup lang="ts">
import { useId, useTemplateRef } from 'vue';
import { RotateCw } from 'lucide-vue-next';
import AppTooltip from '../../../shared/ui/AppTooltip.vue';

withDefaults(defineProps<{ busy: boolean; accepted?: boolean; label?: string; hint?: string }>(), {
  label: 'Перерисовать фон',
});
const button = useTemplateRef('button');
const hintId = useId();
</script>
<template>
  <button
    ref="button"
    type="button"
    class="secondary redraw"
    :disabled="busy"
    :aria-label="label"
    :aria-describedby="hintId"
  >
    <RotateCw
      :size="15"
      aria-hidden="true"
    />{{ label }}
    <AppTooltip
      :id="hintId"
      :anchor="button"
      :title="label"
      :description="
        hint ??
        (accepted
          ? 'Создаст новый фон с другим сидом для этой рамки и маски. Новый вариант потребуется снова принять для набора.'
          : 'Создаст новый фон с другим сидом для этой рамки и маски.')
      "
    />
  </button>
</template>
<style scoped>
.redraw {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 32px;
  padding: 5px 10px;
  font-size: 0.82rem;
}
</style>
