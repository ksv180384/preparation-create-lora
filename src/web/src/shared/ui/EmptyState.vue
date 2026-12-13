<script setup lang="ts">
import type { Component } from 'vue';
defineProps<{ icon: Component; title: string; description?: string }>();
</script>
<template>
  <div class="empty-state">
    <span class="empty-symbol"
      ><component
        :is="icon"
        :size="28"
        :stroke-width="1.5"
        aria-hidden="true"
    /></span>
    <h3>{{ title }}</h3>
    <p v-if="description">{{ description }}</p>
    <slot />
  </div>
</template>
<style scoped>
.empty-state {
  min-width: 0;
  display: grid;
  justify-items: center;
  align-content: center;
  gap: 9px;
  text-align: center;
  padding: 34px 18px;
}
.empty-symbol {
  display: grid;
  place-items: center;
  width: 58px;
  height: 54px;
  margin-bottom: 6px;
  border-radius: 17px;
  color: #7354b5;
  border: 1px solid #e1d8f6;
  background: linear-gradient(145deg, #f9f6ff, #e6def7);
}
.empty-state p {
  margin: 0;
  max-width: 43ch;
  font-size: 0.9rem;
  line-height: 1.55;
  color: var(--muted);
}
</style>
