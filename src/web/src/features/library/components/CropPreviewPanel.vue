<script setup lang="ts">
defineProps<{ title: string; size?: number[] }>();
</script>
<template>
  <section class="preview-panel">
    <header class="preview-head">
      <strong>{{ title }}</strong
      ><span
        v-if="size"
        class="pixel-size"
        >{{ size.join(' × ') }}</span
      ><slot name="action" />
    </header>
    <div class="preview-stage"><slot /></div>
    <div
      v-if="$slots.controls"
      class="preview-controls"
    >
      <slot name="controls" />
    </div>
  </section>
</template>
<style scoped>
.preview-panel {
  border: 1px solid var(--line);
  border-radius: 11px;
  background: white;
  min-width: 0;
  align-self: start;
  overflow: hidden;
}
.preview-head {
  min-height: 42px;
  padding: 7px 12px;
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.preview-head strong {
  font-size: 0.9rem;
  font-weight: 660;
  flex: 1;
}
.pixel-size {
  font-size: 0.77rem;
  color: var(--muted);
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.preview-stage {
  box-sizing: border-box;
  height: clamp(215px, 37vh, 410px);
  min-width: 0;
  padding: 11px;
  background: #282530;
  display: grid;
  grid-template: minmax(0, 1fr) / minmax(0, 1fr);
}
.preview-controls {
  padding: 12px 14px;
}
</style>
