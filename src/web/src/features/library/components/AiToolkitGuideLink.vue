<script setup lang="ts">
import { BookOpen } from 'lucide-vue-next';
defineProps<{ profile?: string }>();
</script>
<template>
  <RouterLink
    class="toolkit-link"
    :to="{ name: 'help', query: profile ? { model: profile } : {}, hash: '#ai-toolkit' }"
  >
    <BookOpen
      :size="15"
      aria-hidden="true"
    />Настройка AI Toolkit
  </RouterLink>
</template>
<style scoped>
.toolkit-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 32px;
  font-size: 0.88rem;
  color: #604383;
  text-decoration: underline;
  text-underline-offset: 3px;
}
</style>
