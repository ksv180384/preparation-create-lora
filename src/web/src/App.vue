<script setup lang="ts">
import { RouterView } from 'vue-router';
</script>

<template>
  <main>
    <header>LoRA Dataset Studio</header>
    <RouterView />
  </main>
</template>

<style>
:root {
  color: #202b28;
  background: #f4f5ef;
  font-family: 'Inter', system-ui, sans-serif;
}
body {
  margin: 0;
}
main {
  max-width: 52rem;
  margin: 0 auto;
  padding: 3rem 1.5rem;
}
header {
  font-weight: 650;
  border-bottom: 1px solid #cdd5cb;
  padding-bottom: 1.25rem;
}
button {
  font: inherit;
  cursor: pointer;
}
button:disabled {
  cursor: wait;
}
</style>
