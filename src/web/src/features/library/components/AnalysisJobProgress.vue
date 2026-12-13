<script setup lang="ts">
import { computed } from 'vue';
import type { Job } from '../../jobs/stores/jobFeed';
const props = defineProps<{ job: Job; title: string }>();
const waiting = computed(() =>
  ['queued', 'waiting_resource', 'retry_wait'].reduce(
    (sum, state) => sum + (props.job.counts[state] ?? 0),
    0,
  ),
);
const working = computed(
  () => (props.job.counts.running ?? 0) + (props.job.counts.publishing ?? 0),
);
</script>
<template>
  <div
    class="job-progress"
    role="status"
  >
    <strong>{{ title }}</strong>
    <progress
      :value="job.terminal_items"
      :max="job.total_items"
      :aria-label="title"
    />
    <span>Готово {{ job.counts.succeeded ?? 0 }} из {{ job.total_items }}</span>
    <span v-if="working">Обрабатывается {{ working }}</span>
    <span v-if="waiting">Ожидают {{ waiting }}</span>
    <span v-if="job.status === 'waiting_resource'">Ожидание свободного обработчика</span>
    <span v-if="job.status === 'paused'">На паузе</span>
    <span v-if="job.counts.failed">С ошибкой {{ job.counts.failed }}</span>
    <span v-if="job.counts.cancelled">Отменено {{ job.counts.cancelled }}</span>
    <span v-if="job.counts.skipped">Пропущено {{ job.counts.skipped }}</span>
  </div>
</template>
<style scoped>
.job-progress {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px 12px;
  padding: 10px 12px;
  margin-block: 8px;
  border-radius: 8px;
  background: var(--pale);
  font-size: 0.86rem;
}
progress {
  accent-color: #735092;
  max-width: 110px;
}
</style>
