<script setup lang="ts">
import type { Component } from 'vue';
defineProps<{ title: string; icon: Component }>();
</script>
<template>
  <section
    class="quality-section"
    :aria-label="title"
  >
    <h3>
      <span
        ><component
          :is="icon"
          :size="18"
          aria-hidden="true" /></span
      >{{ title }}
    </h3>
    <slot />
  </section>
</template>
<style scoped>
.quality-section {
  min-width: 0;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 12px;
  border: 1px solid var(--line);
  border-radius: 14px;
  padding: clamp(14px, 2vw, 21px);
  background: white;
}
h3 {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  font-size: 1rem;
  line-height: 1.3;
}
h3 span {
  display: grid;
  place-items: center;
  flex: none;
  width: 31px;
  height: 31px;
  border-radius: 9px;
  background: #f1ecf7;
  color: #684785;
}
</style>
