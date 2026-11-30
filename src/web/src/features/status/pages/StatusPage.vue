<script setup lang="ts">
import { onMounted } from 'vue';
import { useStatusStore } from '../stores/status';

const status = useStatusStore();
const labels = { database: 'PostgreSQL', realtime: 'Realtime' } as const;
onMounted(status.refresh);
</script>

<template>
  <section aria-labelledby="status-title">
    <h1 id="status-title">Состояние сервисов</h1>
    <div
      aria-live="polite"
      :aria-busy="status.loading"
    >
      <p v-if="status.error">Не удалось получить состояние сервисов из API.</p>
      <dl v-else-if="status.services">
        <div
          v-for="(label, key) in labels"
          :key="key"
        >
          <dt>{{ label }}</dt>
          <dd>{{ status.services[key] === 'available' ? 'Доступен' : 'Недоступен' }}</dd>
        </div>
      </dl>
      <p v-else>Проверяем подключение…</p>
    </div>
    <button
      type="button"
      :disabled="status.loading"
      @click="status.refresh"
    >
      Проверить снова
    </button>
  </section>
</template>

<style scoped>
section {
  margin-top: 3rem;
}
h1 {
  font-size: clamp(1.8rem, 5vw, 3rem);
  margin-bottom: 1.5rem;
}
dl > div {
  display: flex;
  justify-content: space-between;
  padding: 1rem 0;
  border-top: 1px solid #cdd5cb;
}
dt {
  font-weight: 600;
}
button {
  border: 1px solid #275448;
  background: #275448;
  color: white;
  padding: 0.6rem 1rem;
  border-radius: 5px;
}
</style>
