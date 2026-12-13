<script setup lang="ts">
import { Database, Download, Images, Radio, RefreshCw } from 'lucide-vue-next';
import PageHeading from '../../../shared/ui/PageHeading.vue';
import { onMounted, ref } from 'vue';
import { apiData, errorText } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';
import RequestState from '../../../shared/ui/RequestState.vue';
import { useStatusStore } from '../stores/status';

type Metrics = {
  queue: {
    waiting: number;
    oldest_seconds: number | null;
    failures_24h: number;
    retries_24h: number;
  };
  outbox: { undelivered: number; oldest_seconds: number | null };
  disk: { free_bytes: number | null; low: boolean | null };
};
const metrics = ref<Metrics | null>(null),
  problem = ref('');
async function refresh() {
  await status.refresh();
  try {
    await openSession();
    metrics.value = await apiData<Metrics>('diagnostics');
    problem.value = '';
  } catch (e) {
    problem.value = errorText(e);
  }
}
type Cleanup = {
  hash: string;
  attempt_files: number;
  bytes: number;
  delivered_events: number;
  expired_cache: number;
  applied: boolean;
};
const cleanup = ref<Cleanup | null>(null),
  cleaning = ref(false);
async function retention(apply = false) {
  if (cleaning.value) {
    return;
  }
  cleaning.value = true;
  try {
    await openSession();
    cleanup.value = await apiData<Cleanup>(
      'maintenance/retention',
      apply ? 'POST' : 'GET',
      apply ? { hash: cleanup.value?.hash } : undefined,
    );
    problem.value = '';
  } catch (e) {
    cleanup.value = null;
    problem.value = errorText(e);
  } finally {
    cleaning.value = false;
  }
}
const status = useStatusStore();
const labels = { database: 'База данных PostgreSQL', realtime: 'Служба уведомлений' } as const;
onMounted(refresh);
</script>

<template>
  <section>
    <PageHeading
      title="Состояние сервисов"
      description="Доступность сервисов, очередь обработки и место для файлов."
    >
      <button
        class="secondary"
        :disabled="status.loading"
        @click="refresh"
      >
        <RefreshCw :size="16" />Проверить снова
      </button>
    </PageHeading>
    <RequestState
      :loading="status.loading"
      :error="status.error ? 'Не удалось получить состояние сервисов из API.' : undefined"
    >
      <dl
        v-if="status.services"
        class="service-grid"
      >
        <div
          v-for="(label, key) in labels"
          :key="key"
          class="service-card panel"
        >
          <component
            :is="key === 'database' ? Database : Radio"
            :size="21"
            aria-hidden="true"
          />
          <div>
            <dt>{{ label }}</dt>
            <dd :class="{ available: status.services[key] === 'available' }">
              {{ status.services[key] === 'available' ? 'Доступен' : 'Недоступен' }}
            </dd>
          </div>
        </div>
      </dl>
    </RequestState>
    <section
      v-if="metrics"
      class="panel panel-body"
    >
      <h2>Ресурсы студии</h2>
      <dl class="metric-list">
        <div>
          <dt>Очередь</dt>
          <dd>
            {{ metrics.queue.waiting }} в ожидании · старейшее задание
            {{ metrics.queue.oldest_seconds ?? 0 }} с
          </dd>
        </div>
        <div>
          <dt>Попытки за сутки</dt>
          <dd>Повторов {{ metrics.queue.retries_24h }}, ошибок {{ metrics.queue.failures_24h }}</dd>
        </div>
        <div>
          <dt>Доставка событий</dt>
          <dd>
            В ожидании {{ metrics.outbox.undelivered }} · {{ metrics.outbox.oldest_seconds ?? 0 }} с
          </dd>
        </div>
        <div>
          <dt>Свободное место</dt>
          <dd>
            {{
              metrics.disk.free_bytes === null
                ? 'Неизвестно'
                : (metrics.disk.free_bytes / 2 ** 30).toFixed(1) + ' ГиБ'
            }}
            <strong v-if="metrics.disk.low">Мало свободного места</strong>
          </dd>
        </div>
      </dl>
      <a
        class="secondary"
        href="/api/diagnostics?download=1"
        download
        ><Download :size="15" />Скачать диагностический отчёт</a
      >
    </section>
    <section class="panel panel-body">
      <h2>Файлы ComfyUI без записи о запуске</h2>
      <p>Посмотрите исходные изображения и результаты рядом и выберите, какие файлы удалить.</p>
      <RouterLink
        class="secondary"
        :to="{ name: 'comfy-files' }"
        ><Images :size="16" />Посмотреть изображения</RouterLink
      >
    </section>
    <details class="panel panel-body">
      <summary>Очистка временных данных</summary>
      <button
        class="secondary"
        :disabled="cleaning"
        @click="retention()"
      >
        Рассчитать объём очистки
      </button>
      <p v-if="cleanup">
        {{ cleanup.applied ? 'Очищено' : 'Доступно для очистки' }} · файлов попыток
        {{ cleanup.attempt_files }} ({{ (cleanup.bytes / 1048576).toFixed(2) }} МиБ), записей кеша
        {{ cleanup.expired_cache }}, доставленных событий {{ cleanup.delivered_events }}.
      </p>
      <button
        v-if="
          cleanup &&
          !cleanup.applied &&
          (cleanup.attempt_files || cleanup.expired_cache || cleanup.delivered_events)
        "
        class="secondary"
        :disabled="cleaning"
        @click="retention(true)"
      >
        Очистить перечисленные временные данные
      </button>
    </details>
    <p
      v-if="problem"
      role="alert"
    >
      {{ problem }}
    </p>
  </section>
</template>
<style scoped>
.service-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 235px), 1fr));
  gap: 14px;
  margin-bottom: 16px;
}
.service-card {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 18px;
}
.service-card svg {
  color: #745796;
}
.service-card dt {
  font-weight: 630;
}
.service-card dd {
  color: #904958;
  font-size: 0.85rem;
}
.service-card .available {
  color: #327353;
}
.metric-list {
  margin-bottom: 16px;
}
.metric-list > div {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
  border-bottom: 1px solid var(--line);
  padding: 10px 0;
}
.metric-list dt {
  font-weight: 600;
}
.metric-list dd {
  color: var(--muted);
}
</style>
