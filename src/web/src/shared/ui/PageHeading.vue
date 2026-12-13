<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>
<template>
  <header class="screen-heading">
    <div>
      <h1>{{ title }}</h1>
      <p v-if="description">{{ description }}</p>
    </div>
    <div
      v-if="$slots.default"
      class="heading-actions"
    >
      <slot />
    </div>
  </header>
</template>
<style scoped>
.screen-heading {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 16px;
  margin-bottom: 24px;
}
.screen-heading > div {
  min-width: 0;
}
.screen-heading p {
  max-width: 68ch;
  margin-top: 7px;
  color: var(--muted);
}
</style>
