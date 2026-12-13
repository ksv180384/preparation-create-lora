<script setup lang="ts">
import { computed, onMounted, onUnmounted, useTemplateRef, watch } from 'vue';
import { RouterLink, RouterView, useRoute } from 'vue-router';
import { ChevronRight, House, Menu } from 'lucide-vue-next';
import '../../../template/assets/build/studio.css';
import './shared/ui/studio.css';
import StudioSidebar from './shared/ui/StudioSidebar.vue';
import AppToasts from './shared/ui/AppToasts.vue';
import CollectionNav from './features/library/components/CollectionNav.vue';
import { useJobFeed } from './features/jobs/stores/jobFeed';

const route = useRoute();
const main = useTemplateRef('main');
const drawer = useTemplateRef('drawer');
const feed = useJobFeed();
const titles: Record<string, string> = {
  collections: 'Коллекции',
  jobs: 'Центр задач',
  status: 'Диагностика',
  help: 'Справка',
  gallery: 'Исходники',
  import: 'Импорт',
  viewer: 'Редактор кадра',
  drafts: 'Наборы',
  exports: 'Экспорты',
  lmstudio: 'Модельные сервисы',
};
const page = computed(() => titles[String(route.name)]);
const collection = computed(() => String(route.params.collection ?? ''));
const section = computed(() => (collection.value ? 'collections' : String(route.name)));
function closeDrawer() {
  drawer.value?.close();
}
let stop: (() => void) | undefined;
const wide = window.matchMedia('(min-width: 801px)');
function resize() {
  if (wide.matches) {
    closeDrawer();
  }
}
onMounted(() => {
  stop = feed.start();
  wide.addEventListener('change', resize);
});
onUnmounted(() => {
  stop?.();
  wide.removeEventListener('change', resize);
});
watch(
  () => route.path,
  () => {
    closeDrawer();
    main.value?.scrollTo(0, 0);
  },
);
watch(
  page,
  (title) => {
    if (title) {
      document.title = title + ' · LoRA Studio';
    }
  },
  { immediate: true },
);
</script>
<template>
  <a
    class="skip"
    href="#content"
    @click.prevent="main?.focus()"
    >К содержимому</a
  >
  <AppToasts />
  <div class="studio-shell">
    <aside class="desktop-sidebar">
      <StudioSidebar
        :section="section"
        :connection="feed.connection"
      />
    </aside>
    <dialog
      ref="drawer"
      class="studio-drawer"
      aria-label="Навигация студии"
      @click.self="closeDrawer"
    >
      <StudioSidebar
        mobile
        :section="section"
        :connection="feed.connection"
        @navigate="closeDrawer"
        @close="closeDrawer"
      />
    </dialog>
    <div class="body-shell">
      <header class="topbar">
        <nav
          class="crumbs"
          aria-label="Путь к странице"
        >
          <button
            class="icon-btn mobile-menu"
            aria-label="Открыть навигацию"
            aria-haspopup="dialog"
            @click="drawer?.showModal()"
          >
            <Menu :size="19" />
          </button>
          <RouterLink
            class="crumb-home"
            :to="{ name: 'collections' }"
            ><House
              :size="16"
              aria-hidden="true"
            />Студия</RouterLink
          >
          <ChevronRight
            :size="14"
            aria-hidden="true"
          />
          <template v-if="collection"
            ><RouterLink :to="{ name: 'collections' }">Коллекции</RouterLink
            ><ChevronRight
              :size="14"
              aria-hidden="true"
          /></template>
          <strong aria-current="page">{{ page }}</strong>
        </nav>
      </header>
      <main
        id="content"
        ref="main"
        tabindex="-1"
        class="main-scroll"
      >
        <div class="page-body">
          <CollectionNav
            v-if="collection"
            :collection="collection"
          />
          <RouterView :key="route.path" />
        </div>
      </main>
    </div>
  </div>
</template>
<style scoped>
.desktop-sidebar {
  min-height: 0;
}
.studio-drawer {
  position: fixed;
  inset: 0 auto 0 0;
  width: min(290px, 85vw);
  height: 100dvh;
  max-height: 100dvh;
  max-width: 100vw;
  margin: 0;
  padding: 0;
  border: 0;
}
.studio-drawer::backdrop {
  background: #19132388;
}
.crumbs {
  gap: 8px;
}
.crumbs > svg {
  flex: none;
  color: #a7a0b7;
}
.crumb-home:hover,
.crumbs a:hover {
  color: var(--violet);
}
@media (max-width: 800px) {
  .desktop-sidebar {
    display: none;
  }
}
@media (max-width: 460px) {
  .crumbs .crumb-home,
  .crumbs .crumb-home + svg {
    display: none;
  }
}
</style>
