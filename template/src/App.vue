<script setup>
import {
  computed,
  ref,
  watch,
  onMounted,
  onBeforeUnmount,
  nextTick,
} from "vue";
import {
  db,
  active,
  collection,
  reviewImages,
  route,
  go,
  dialog,
  openDialog,
  closeDialog,
  notice,
  viewFor,
} from "./store";
import Library from "./Library.vue";
import Collection from "./Collection.vue";
import Datasets from "./Datasets.vue";
import Operations from "./Operations.vue";
import Review from "./Review.vue";
import Editor from "./Editor.vue";
import Dialogs from "./Dialogs.vue";
const nav = [
  { id: "library", label: "Библиотека", icon: "LibraryBig" },
  { id: "datasets", label: "Наборы данных", icon: "Layers3" },
  { id: "review", label: "На проверку", icon: "ScanLine" },
  { id: "exports", label: "Экспорты", icon: "PackageOpen" },
  { id: "tasks", label: "Центр задач", icon: "ListChecks" },
  { id: "quality", label: "Аналитика", icon: "ChartNoAxesColumn" },
  { id: "settings", label: "Настройки", icon: "Settings2" },
  { id: "trash", label: "Корзина", icon: "Trash2" },
];
const mobile = ref(false),
  main = ref(null);
const page = computed(() => route.value[0] || "library");
const parent = computed(
  () =>
    ({ collection: "library", editor: "library", dataset: "datasets" })[
      page.value
    ] || page.value,
);
const item = computed(() => nav.find((n) => n.id === parent.value));
const detail = computed(() =>
  page.value === "collection"
    ? collection(route.value[1])?.name
    : page.value === "editor"
      ? "Редактор кадра"
      : page.value === "dataset"
        ? db.sets.find((s) => s.id === route.value[1])?.name
        : "",
);
const valid = computed(
  () =>
    item.value &&
    (page.value !== "collection" ||
      (collection(route.value[1]) && !collection(route.value[1]).deleted)) &&
    (page.value !== "editor" ||
      db.images.some((i) => i.id === route.value[1] && !i.deleted)) &&
    (page.value !== "dataset" ||
      db.sets.some((s) => s.id === route.value[1] && !s.deleted)),
);
let previousFocus;
watch(dialog, (value, old) => {
  if (value && !old) previousFocus = document.activeElement;
  if (!value && old)
    nextTick(() => previousFocus?.isConnected && previousFocus.focus());
});
watch(
  route,
  async (newRoute, oldRoute) => {
    if (oldRoute?.[0] === "collection" && main.value)
      viewFor(oldRoute[1]).scroll = main.value.scrollTop;
    mobile.value = false;
    closeDialog();
    await nextTick();
    if (main.value)
      main.value.scrollTop =
        newRoute[0] === "collection" ? viewFor(newRoute[1]).scroll : 0;
  },
  { flush: "pre" },
);
watch(
  [item, detail],
  () => {
    document.title =
      (detail.value || item.value?.label || "Страница") + " · LoRA Studio";
  },
  { immediate: true },
);
function keys(e) {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") {
    e.preventDefault();
    openDialog("search");
  }
  if (e.key === "Escape") {
    closeDialog();
    mobile.value = false;
  }
}
onMounted(() => window.addEventListener("keydown", keys));
onBeforeUnmount(() => window.removeEventListener("keydown", keys));
</script>
<template>
  <a class="skip" href="#content" @click.prevent="main.focus()"
    >К содержимому</a
  >
  <div class="studio-shell">
    <button
      v-if="mobile"
      class="nav-scrim"
      aria-label="Закрыть навигацию"
      @click="mobile = false"
    ></button>
    <aside class="sidebar" :class="{ opened: mobile }">
      <a href="#/library" class="brand"
        ><img src="assets/mark.svg" width="38" height="38" alt="" />
        <div>
          <strong>LoRA <span>Studio</span></strong
          ><small>Dataset workspace</small>
        </div></a
      >
      <nav aria-label="Основная навигация">
        <template v-for="(n, k) in nav" :key="n.id">
          <div v-if="k === 0 || k === 4 || k === 6" class="nav-group">
            {{
              k === 0
                ? "Рабочее пространство"
                : k === 4
                  ? "Мониторинг"
                  : "Система"
            }}
          </div>
          <a
            :href="'#/' + n.id"
            :class="['nav-item', { active: parent === n.id }]"
            :aria-current="parent === n.id ? 'page' : undefined"
          >
            <Icon :name="n.icon" :size="19" /><span>{{ n.label }}</span
            ><b v-if="n.id === 'review' && reviewImages.length">{{
              reviewImages.length
            }}</b>
          </a>
        </template>
      </nav>
      <div class="local-box">
        <span class="local-icon"><Icon name="Monitor" :size="18" /></span>
        <div>
          <strong>Локальная студия</strong><small><i></i>Деморежим</small>
        </div>
      </div>
    </aside>
    <div class="body-shell">
      <header class="topbar">
        <div class="crumbs">
          <button
            class="icon-btn mobile-menu"
            aria-label="Открыть навигацию"
            @click="mobile = true"
          >
            <Icon name="Menu" /></button
          ><span class="crumb-home"
            ><Icon name="PanelLeft" :size="16" />Студия</span
          ><span class="sep">/</span
          ><a :href="'#/' + (item?.id || 'library')">{{
            item?.label || "Страница"
          }}</a
          ><template v-if="detail"
            ><span class="sep">/</span><strong>{{ detail }}</strong></template
          >
        </div>
        <div class="top-actions">
          <button class="global-search" @click="openDialog('search')">
            <Icon name="Search" :size="16" /><span>Поиск</span
            ><kbd>Ctrl K</kbd></button
          ><span class="divider"></span
          ><span class="avatar" title="Локальная студия">LS</span>
        </div>
      </header>
      <main ref="main" id="content" tabindex="-1" class="main-scroll">
        <div class="page-body">
          <div v-if="!valid" class="empty">
            <Icon name="FolderOpen" />
            <h1>Страница недоступна</h1>
            <a href="#/library" class="primary">В библиотеку</a>
          </div>
          <Library v-else-if="page === 'library'" />
          <Collection
            v-else-if="page === 'collection'"
            :key="route[1]"
            :id="route[1]"
          />
          <Editor
            v-else-if="page === 'editor'"
            :key="route[1]"
            :id="route[1]"
          />
          <Review v-else-if="page === 'review'" />
          <Datasets
            v-else-if="
              page === 'datasets' || page === 'dataset' || page === 'exports'
            "
            :key="page + route[1]"
            :page="page"
            :id="route[1]"
          />
          <Operations v-else :key="page" :page="page" />
        </div>
      </main>
    </div>
  </div>
  <Dialogs v-if="dialog" :key="dialog.kind" />
  <Transition name="toast"
    ><div v-if="notice" class="toast" role="status">
      <Icon name="Info" :size="17" />{{ notice }}
    </div></Transition
  >
</template>
