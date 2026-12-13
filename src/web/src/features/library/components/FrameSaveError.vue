<script setup lang="ts">
defineProps<{ message: string; field: 'маску' | 'рамку'; conflict?: boolean }>();
const emit = defineEmits<{ retry: [] }>();
</script>
<template>
  <div
    v-if="message"
    class="save-error"
  >
    <button
      class="secondary"
      type="button"
      :title="message"
      @click="emit('retry')"
    >
      {{ conflict ? 'Сохранить мою ' + field : 'Повторить сохранение' }}
    </button>
  </div>
</template>
<style scoped>
.save-error {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 6px 12px;
  background: #fff0d9;
  color: #673d17;
  font-size: 0.84rem;
}
</style>
