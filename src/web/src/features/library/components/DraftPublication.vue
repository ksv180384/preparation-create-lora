<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { Archive, History, Layers } from 'lucide-vue-next';
import { useRoute } from 'vue-router';
import { apiData } from '../../../shared/api/apiData';
import type { PublishedVersion } from '../api/publication';
import PublicationCheck from './PublicationCheck.vue';
import PublishedVersionCard from './PublishedVersionCard.vue';

const props = defineProps<{
  draft: string;
  version: number;
  dirty: boolean;
  collection: string;
  active: boolean;
  items: { id: string; name: string; included: boolean }[];
}>();
const emit = defineEmits<{ fork: [id: string]; editFrame: [id: string]; frames: [] }>();
const route = useRoute();
const revisions = ref<PublishedVersion[]>([]);
const scope = ref<'draft' | 'collection'>('draft');
const loading = ref(false);
const error = ref('');
const announcement = ref('');
const download = ref('');
const history = useTemplateRef('history');
const currentVersions = computed(() => revisions.value.filter((r) => r.draft_id === props.draft));
const visibleVersions = computed(() =>
  scope.value === 'collection' ? revisions.value : currentVersions.value,
);
let request = 0;
async function list() {
  const turn = ++request;
  loading.value = true;
  error.value = '';
  try {
    const rows = await apiData<PublishedVersion[]>(
      'collections/' + props.collection + '/revisions',
    );
    if (turn === request) {
      revisions.value = rows;
    }
  } catch (e) {
    if (turn === request) {
      error.value = e instanceof Error ? e.message : 'Не удалось загрузить версии.';
    }
  } finally {
    if (turn === request) {
      loading.value = false;
    }
  }
}
watch(
  () => props.active,
  (active) => {
    if (active) {
      void list();
    }
  },
  { immediate: true },
);
watch(
  [() => route.hash, revisions, () => props.active],
  async () => {
    if (!props.active || !route.hash.startsWith('#revision-')) {
      return;
    }
    const version = revisions.value.find((r) => '#revision-' + r.id === route.hash);
    if (!version) {
      return;
    }
    if (version.draft_id !== props.draft) {
      scope.value = 'collection';
    }
    await nextTick();
    document.getElementById('revision-' + version.id)?.scrollIntoView({ block: 'nearest' });
  },
  { flush: 'post' },
);
async function published(id: string, withZip: boolean) {
  announcement.value = 'Версия опубликована.';
  if (withZip) {
    download.value = id;
  }
  await list();
  await nextTick();
  document.getElementById('revision-' + id)?.scrollIntoView({ block: 'nearest' });
}
async function removed(id: string) {
  const index = visibleVersions.value.findIndex((r) => r.id === id);
  request++;
  loading.value = false;
  revisions.value = revisions.value.filter((r) => r.id !== id);
  announcement.value = '';
  await nextTick();
  const next = visibleVersions.value[index] ?? visibleVersions.value[index - 1];
  (next ? document.getElementById('revision-' + next.id) : history.value)?.focus({
    preventScroll: true,
  });
}
</script>
<template>
  <div class="publication">
    <PublicationCheck
      :draft="draft"
      :version="version"
      :dirty="dirty"
      :items="items"
      @published="published"
      @edit-frame="emit('editFrame', $event)"
      @frames="emit('frames')"
    />
    <section
      class="versions"
      aria-label="Опубликованные версии коллекции"
    >
      <header class="history-heading">
        <div>
          <h3
            ref="history"
            tabindex="-1"
          >
            <History
              :size="19"
              aria-hidden="true"
            />Опубликованные версии
          </h3>
          <p>Выберите версию, чтобы скачать её изображения и подписи одним ZIP-файлом.</p>
        </div>
        <RouterLink
          class="exports-link"
          :to="{ name: 'exports', params: { collection } }"
          ><Archive
            :size="15"
            aria-hidden="true"
          />Все экспорты</RouterLink
        >
      </header>
      <div
        v-if="revisions.length > currentVersions.length"
        class="segmented"
        role="group"
        aria-label="Какие версии показать"
      >
        <button
          type="button"
          :aria-pressed="scope === 'draft'"
          @click="scope = 'draft'"
        >
          Этот набор · {{ currentVersions.length }}
        </button>
        <button
          type="button"
          :aria-pressed="scope === 'collection'"
          @click="scope = 'collection'"
        >
          Вся коллекция · {{ revisions.length }}
        </button>
      </div>
      <p
        v-if="announcement"
        role="status"
      >
        {{ announcement }}
      </p>
      <p
        v-if="error"
        role="alert"
      >
        {{ error }}
        <button
          class="secondary"
          type="button"
          @click="list"
        >
          Повторить загрузку
        </button>
      </p>
      <p
        v-if="loading && !revisions.length"
        role="status"
      >
        Загружаем версии…
      </p>
      <div
        v-else-if="!error && !visibleVersions.length"
        class="empty"
      >
        <Layers
          :size="21"
          aria-hidden="true"
        />
        <div>
          <strong>У набора пока нет публикаций</strong>
          <p>Проверьте набор и опубликуйте первую версию. Здесь появится кнопка «Скачать ZIP».</p>
        </div>
      </div>
      <PublishedVersionCard
        v-for="r in visibleVersions"
        :key="r.id"
        :revision="r"
        :collection="collection"
        :dirty="dirty"
        :download="download === r.id"
        @started="download = ''"
        @fork="emit('fork', $event)"
        @removed="removed"
      />
    </section>
  </div>
</template>
<style scoped>
.publication,
.versions {
  display: grid;
  min-width: 0;
}
.publication {
  gap: 24px;
}
.versions {
  gap: 10px;
}
.history-heading,
.history-heading h3,
.exports-link,
.empty {
  display: flex;
  align-items: center;
  gap: 8px;
}
.history-heading {
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 8px 18px;
}
h3 {
  font-size: 1.04rem;
  margin: 0;
}
h3 svg,
.empty svg {
  color: #755987;
  flex: none;
}
p {
  margin: 4px 0 0;
  color: var(--muted);
  font-size: 0.87rem;
  line-height: 1.5;
}
.exports-link {
  color: #66428c;
  font-size: 0.85rem;
  text-decoration: underline;
  text-underline-offset: 3px;
  min-height: 32px;
}
.segmented {
  width: fit-content;
}
.empty {
  border: 1px dashed #d9cfe0;
  border-radius: 10px;
  gap: 12px;
  padding: 18px;
  background: #fbfafc;
}
.empty strong {
  font-size: 0.9rem;
}
</style>
