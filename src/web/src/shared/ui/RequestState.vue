<script setup lang="ts">
defineProps<{ loading: boolean; error?: string }>();
</script>
<template>
  <div
    aria-live="polite"
    :aria-busy="loading"
  >
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <p v-else-if="loading">Загрузка…</p>
    <slot v-else />
  </div>
</template>
