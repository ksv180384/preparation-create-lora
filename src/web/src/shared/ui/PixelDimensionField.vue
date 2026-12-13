<script setup lang="ts">
defineProps<{
  label: string;
  name: string;
  modelValue: number | '';
  min: number;
  max: number;
  step?: number;
  disabled?: boolean;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: number | '']; focus: []; commit: [] }>();
function read(e: Event) {
  const value = (e.currentTarget as HTMLInputElement).valueAsNumber;
  emit('update:modelValue', Number.isFinite(value) ? value : '');
}
function blur(e: KeyboardEvent) {
  (e.currentTarget as HTMLInputElement).blur();
}
</script>
<template>
  <label class="pixel-field"
    ><span>{{ label }}</span>
    <span class="input-shell"
      ><input
        type="number"
        inputmode="numeric"
        :aria-label="name"
        :value="modelValue"
        :min="min"
        :max="max"
        :step="step ?? 1"
        :disabled="disabled"
        @input="read"
        @focus="emit('focus')"
        @blur="emit('commit')"
        @keydown.enter.prevent="blur"
      /><small aria-hidden="true">пикс.</small></span
    >
  </label>
</template>
<style scoped>
.pixel-field {
  display: grid;
  gap: 4px;
  min-width: 0;
  color: var(--muted);
  font-size: 0.77rem;
  font-weight: 550;
}
.input-shell {
  display: flex;
  align-items: center;
  min-width: 0;
  border: 1px solid #d6cfdd;
  border-radius: 7px;
  background: white;
}
.input-shell:focus-within {
  border-color: var(--violet);
  outline: 2px solid #7450b62c;
}
.pixel-field .input-shell input {
  box-sizing: border-box;
  min-width: 0;
  width: 100%;
  height: 34px;
  padding: 4px 0 4px 9px;
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: var(--ink);
  font: inherit;
  font-weight: 650;
  font-size: 0.88rem;
  font-variant-numeric: tabular-nums;
  outline: none;
}
.input-shell small {
  padding: 0 8px 0 2px;
  color: var(--muted);
  font-size: 0.69rem;
  font-weight: 450;
}
</style>
