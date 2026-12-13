<script setup lang="ts">
import AppTooltip from '../../../shared/ui/AppTooltip.vue';
import { useId, useTemplateRef, type Component } from 'vue';

const props = withDefaults(
  defineProps<{
    icon: Component;
    label: string;
    hint: string;
    pressed?: boolean | null;
    unavailable?: boolean;
  }>(),
  { pressed: null },
);
const emit = defineEmits<{ click: [event: MouseEvent] }>();
const hintId = useId();
const button = useTemplateRef('button');
</script>
<template>
  <button
    ref="button"
    type="button"
    class="option-button"
    :aria-label="label"
    :aria-pressed="pressed ?? undefined"
    :aria-disabled="unavailable || undefined"
    :aria-describedby="hintId"
    @click="!props.unavailable && emit('click', $event)"
  >
    <component
      :is="icon"
      :size="18"
      aria-hidden="true"
    />
    <slot name="badge" />
    <AppTooltip
      :id="hintId"
      :anchor="button"
      :title="label"
      :description="hint"
    />
  </button>
</template>
<style scoped>
.option-button {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 34px;
  height: 34px;
  padding: 0;
  border: 1px solid #736a7d;
  border-radius: 6px;
  background: #37333e;
  color: #eee9f2;
  font-size: inherit;
  font-weight: 580;
  white-space: nowrap;
}
.option-button[aria-pressed='true'] {
  background: #dfcdf6;
  border-color: #e7d8f8;
  color: #38244f;
}
.option-button:enabled:hover {
  border-color: #e6d8f4;
}
.option-button:focus-visible {
  outline: 2px solid white;
  outline-offset: 2px;
}
.option-button:disabled {
  opacity: 0.55;
}
.option-button[aria-disabled='true'] {
  color: #bfb9c6;
  background: #302d35;
  border-color: #5b5562;
  cursor: default;
}
</style>
