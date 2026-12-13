<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import LibraryHero from '../components/LibraryHero.vue';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import { Archive, CheckCircle2, FolderOpen, Search, Trash2, X } from 'lucide-vue-next';
import { useRoute, useRouter } from 'vue-router';
import RequestState from '../../../shared/ui/RequestState.vue';
import CollectionRow from '../components/CollectionRow.vue';
import {
  createCollection,
  listCollections,
  openSession,
  type CollectionState,
  type LibraryCard,
  type LibraryCollection,
} from '../api/collections';

const route = useRoute();
const router = useRouter();
const tabs = [
  { state: 'active', label: 'Активные', icon: FolderOpen },
  { state: 'archived', label: 'Архив', icon: Archive },
  { state: 'trash', label: 'Корзина', icon: Trash2 },
] as const;
const state = computed<CollectionState>(() =>
  route.query.state === 'archived' || route.query.state === 'trash' ? route.query.state : 'active',
);
const empty = {
  active: {
    icon: FolderOpen,
    title: 'Пока нет коллекций',
    text: 'Создайте первую коллекцию, чтобы добавить в неё исходники.',
  },
  archived: {
    icon: Archive,
    title: 'Архив пуст',
    text: 'Здесь появятся коллекции, которые вы отправите в архив.',
  },
  trash: {
    icon: Trash2,
    title: 'Корзина пуста',
    text: 'Здесь можно восстановить коллекции, отправленные в корзину.',
  },
};
const query = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''));
const search = ref(query.value);
const name = ref('');
const items = ref<LibraryCard[]>([]);
const next = ref<string | null>(null);
const loading = ref(true);
const saving = ref(false);
const error = ref('');
const createError = ref('');
const created = ref<LibraryCollection>();
const hero = useTemplateRef('hero');
const loadingMore = ref(false);
const moreError = ref('');
let searchTimer: ReturnType<typeof setTimeout>;

let sessionReady = false;
let generation = 0;
let pendingCreate: { name: string; key: string } | undefined;

async function load(more = false) {
  if (more && (loading.value || !next.value)) {
    return;
  }
  const request = ++generation;
  loadingMore.value = more;
  moreError.value = '';
  loading.value = true;
  error.value = '';
  try {
    if (!sessionReady) {
      await openSession();
      sessionReady = true;
    }
    const page = await listCollections(
      state.value,
      query.value,
      more ? (next.value ?? undefined) : undefined,
    );
    if (request === generation) {
      items.value = more ? [...items.value, ...page.data] : page.data;
      next.value = page.meta.next_cursor;
    }
  } catch (reason) {
    if (request === generation) {
      const message = reason instanceof Error ? reason.message : 'Не удалось загрузить коллекции.';
      if (more) {
        moreError.value = message;
      } else {
        error.value = message;
      }
    }
  } finally {
    if (request === generation) {
      loading.value = false;
      loadingMore.value = false;
    }
  }
}
function scheduleSearch() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => void filter(state.value), 250);
}
function collectionChanged() {
  created.value = undefined;
  void load();
}
function resetSearch() {
  search.value = '';
  void filter(state.value);
}
function filter(selected: CollectionState) {
  clearTimeout(searchTimer);
  return router.replace({ query: { state: selected, q: search.value.trim() || undefined } });
}
async function create() {
  if (saving.value) {
    return;
  }
  saving.value = true;
  createError.value = '';
  created.value = undefined;
  try {
    if (!sessionReady) {
      await openSession();
      sessionReady = true;
    }
    const requestedName = name.value.trim();
    if (pendingCreate?.name !== requestedName) {
      pendingCreate = { name: requestedName, key: globalThis.crypto.randomUUID() };
    }
    created.value = (await createCollection(requestedName, pendingCreate.key)).data;
    hero.value?.close();
    pendingCreate = undefined;
    name.value = '';
    search.value = '';
    if (state.value !== 'active' || query.value) {
      await filter('active');
    } else {
      await load();
    }
  } catch (reason) {
    createError.value = reason instanceof Error ? reason.message : 'Не удалось создать коллекцию.';
  } finally {
    saving.value = false;
  }
}
onMounted(() => load());
watch([state, query], () => {
  clearTimeout(searchTimer);
  search.value = query.value;
  void load();
});
onUnmounted(() => clearTimeout(searchTimer));
</script>
<template>
  <section class="library-page">
    <LibraryHero
      ref="hero"
      v-model="name"
      :saving="saving"
      :error="createError"
      @open="createError = ''"
      @create="create"
    />
    <p
      v-if="created"
      role="status"
      class="success-note"
    >
      <CheckCircle2
        :size="17"
        aria-hidden="true"
      />
      <span>Коллекция «{{ created.name }}» создана.</span>
      <RouterLink :to="{ name: 'gallery', params: { collection: created.id } }"
        >Открыть галерею</RouterLink
      >
    </p>
    <section
      class="collections"
      aria-label="Коллекции"
    >
      <div class="library-controls">
        <div
          class="library-tabs"
          role="group"
          aria-label="Состояние коллекций"
        >
          <button
            v-for="tab in tabs"
            :key="tab.state"
            type="button"
            :aria-pressed="state === tab.state"
            @click="filter(tab.state)"
          >
            <component
              :is="tab.icon"
              :size="16"
              aria-hidden="true"
            />{{ tab.label }}
          </button>
        </div>
        <form
          role="search"
          class="library-search"
          @submit.prevent="filter(state)"
        >
          <button
            type="submit"
            aria-label="Найти"
          >
            <Search
              :size="17"
              aria-hidden="true"
            />
          </button>
          <input
            v-model="search"
            type="search"
            aria-label="Поиск коллекций"
            placeholder="Поиск по названию"
            maxlength="255"
            @input="scheduleSearch"
          />
          <button
            v-if="search"
            type="button"
            aria-label="Очистить поиск"
            @click="resetSearch"
          >
            <X
              :size="15"
              aria-hidden="true"
            />
          </button>
        </form>
      </div>
      <RequestState
        :loading="loading && !loadingMore"
        :error="error"
      >
        <ul
          v-if="items.length"
          class="collection-grid"
        >
          <CollectionRow
            v-for="item in items"
            :key="item.id"
            :item="item"
            @changed="collectionChanged"
          />
        </ul>
        <EmptyState
          v-else-if="query"
          class="library-empty"
          :icon="Search"
          title="Коллекций не найдено"
          :description="'Нет совпадений по запросу «' + query + '».'"
        >
          <button
            type="button"
            class="secondary"
            @click="resetSearch"
          >
            Сбросить поиск
          </button>
        </EmptyState>
        <EmptyState
          v-else
          class="library-empty"
          :icon="empty[state].icon"
          :title="empty[state].title"
          :description="empty[state].text"
        >
          <button
            v-if="state === 'active'"
            type="button"
            class="secondary"
            @click="hero?.open()"
          >
            Создать первую коллекцию
          </button>
        </EmptyState>
        <p
          v-if="moreError"
          role="alert"
        >
          {{ moreError }}
        </p>
        <button
          v-if="next"
          type="button"
          class="secondary list-button"
          :disabled="loading"
          @click="load(true)"
        >
          {{ loadingMore ? 'Загрузка…' : moreError ? 'Повторить загрузку' : 'Показать ещё' }}
        </button>
      </RequestState>
      <button
        v-if="error"
        type="button"
        class="secondary list-button"
        @click="load()"
      >
        Повторить загрузку
      </button>
    </section>
  </section>
</template>
<style scoped>
.collections {
  margin-top: clamp(18px, 2.4vw, 32px);
}
.library-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 18px;
}
.library-tabs,
.library-search {
  display: flex;
  align-items: center;
  min-width: 0;
  border: 1px solid var(--line);
  border-radius: 11px;
}
.library-tabs {
  padding: 3px;
  background: #eeebf1;
}
.library-tabs button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  padding: 7px 13px;
  min-height: 34px;
  border-radius: 8px;
  color: #665e70;
  font-size: 0.88rem;
  font-weight: 600;
}
.library-tabs button[aria-pressed='true'] {
  color: #55368a;
  background: #fff;
  box-shadow: 0 1px 5px #31273f20;
}
.library-tabs button:hover:not([aria-pressed='true']) {
  background: #e6e1ea;
}
.library-search {
  min-height: 42px;
  width: min(100%, 265px);
  background: white;
}
.library-search:focus-within {
  outline: 2px solid #9876bd;
  outline-offset: 1px;
}
.library-search input {
  flex: 1;
  width: 0;
  padding: 6px 6px 6px 0;
  background: transparent;
  border: 0;
  outline: 0;
  font-size: 0.88rem;
}
.library-search input::-webkit-search-cancel-button {
  display: none;
}
.library-search button {
  display: grid;
  place-items: center;
  flex: none;
  width: 36px;
  min-height: 36px;
  color: var(--muted);
}
.collection-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 270px), 1fr));
  align-items: start;
  gap: 18px;
}
.collection-grid > :only-child {
  width: 100%;
  max-width: 480px;
}
.library-empty {
  padding: clamp(35px, 5vw, 70px) 18px;
  border: 1px dashed #d2c8dd;
  border-radius: 16px;
  background: #fcfbfd;
}
.list-button {
  margin: 18px auto 0;
  display: flex;
}
.success-note {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin: 14px 0 0;
  padding: 10px 14px;
  color: #305c42;
  background: #eff7ee;
  border-radius: 9px;
  overflow-wrap: anywhere;
}
.success-note a {
  text-decoration: underline;
  text-underline-offset: 3px;
}
@media (max-width: 680px) {
  .library-controls {
    gap: 10px;
  }
  .library-search {
    flex: 1 1 190px;
  }
  .collection-grid {
    gap: 12px;
  }
}
@media (max-width: 520px) {
  .library-tabs,
  .library-search {
    width: 100%;
  }
  .library-tabs button {
    flex: 1;
    padding-inline: 5px;
    gap: 4px;
  }
}
</style>
