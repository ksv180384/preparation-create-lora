<script setup lang="ts">
defineProps<{ total: number; selectedCount: number; disabled?: boolean; showTotal?: boolean }>();
const emit = defineEmits<{ change: [checked: boolean] }>();
</script>
<template>
  <label class="select-all"
    ><input
      type="checkbox"
      :checked="total > 0 && selectedCount === total"
      :indeterminate="selectedCount > 0 && selectedCount < total"
      :disabled="disabled || !total"
      @change="emit('change', ($event.target as HTMLInputElement).checked)"
    />Выбрать все<span v-if="showTotal && total">({{ total }})</span></label
  >
</template>
<style scoped>
.select-all {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  cursor: pointer;
  font-size: 0.84rem;
  font-weight: 600;
  min-height: 34px;
}
.select-all input {
  width: 16px;
  height: 16px;
  margin: 0 2px 0 0;
  accent-color: var(--violet);
}
.select-all span {
  font-weight: 450;
  color: var(--muted);
  font-variant-numeric: tabular-nums;
}
</style>
