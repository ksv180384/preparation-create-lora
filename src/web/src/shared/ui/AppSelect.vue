<script setup lang="ts" generic="T extends string | number">
const selected = defineModel<T>();
</script>

<template>
  <select
    v-model="selected"
    class="app-select"
  >
    <slot />
  </select>
</template>

<style scoped>
.app-select {
  box-sizing: border-box;
  min-inline-size: 0;
  max-inline-size: 100%;
  min-block-size: 36px;
  appearance: none;
  border: 1px solid #c9c3d1;
  border-radius: 9px;
  padding: 6px 32px 6px 11px;
  background: #fff
    url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16' fill='none'%3E%3Cpath d='m4 6 4 4 4-4' stroke='%23614b78' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E")
    right 9px center / 16px no-repeat;
  color: #302939;
  font: inherit;
  line-height: 1.35;
  text-overflow: ellipsis;
  cursor: pointer;
}
.app-select:hover:enabled {
  border-color: #9c87af;
}
.app-select:focus-visible {
  outline: 2px solid #7956a0;
  outline-offset: 2px;
}
.app-select:disabled {
  background-color: #f3f1f5;
  color: #78717e;
  cursor: default;
}
@supports (appearance: base-select) {
  .app-select,
  .app-select::picker(select) {
    appearance: base-select;
  }
  .app-select::picker-icon {
    display: none;
  }
  .app-select:open {
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16' fill='none'%3E%3Cpath d='m4 10 4-4 4 4' stroke='%23614b78' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
  }
  .app-select::picker(select) {
    max-height: min(20rem, 55dvh);
    max-width: calc(100vw - 16px);
    overflow: auto;
    padding: 4px;
    margin-block: 4px;
    border: 1px solid #d5cedc;
    border-radius: 11px;
    background: white;
    color: #302939;
    box-shadow: 0 8px 24px #30243c21;
  }
  .app-select :slotted(option) {
    min-height: 34px;
    padding: 7px 10px;
    gap: 8px;
    border-radius: 6px;
    overflow-wrap: anywhere;
    white-space: normal;
    cursor: pointer;
  }
  .app-select :slotted(option:checked) {
    background: #efe8f7;
    color: #583477;
    font-weight: 600;
  }
  .app-select :slotted(option:enabled:hover),
  .app-select :slotted(option:focus-visible) {
    background: #e8e1ef;
    outline-offset: -2px;
  }
  .app-select :slotted(option:disabled) {
    color: #847e88;
    cursor: default;
  }
}
@media (forced-colors: active) {
  .app-select {
    appearance: auto;
    background-image: none;
  }
}
</style>
