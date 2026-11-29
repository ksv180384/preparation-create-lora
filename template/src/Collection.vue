<script setup>
import { computed, ref } from "vue";
import {
  collection,
  db,
  imagesOf,
  viewFor,
  openDialog,
  go,
  save,
  toast,
  dateLabel,
} from "./store";
import Datasets from "./Datasets.vue";
const props = defineProps({ id: String });
const c = computed(() => collection(props.id)),
  ui = viewFor(props.id),
  tab = ref("Исходники");
const items = computed(() => imagesOf(props.id));
const visible = computed(() =>
  items.value
    .filter(
      (i) =>
        (ui.filter === "Все" || i.status === ui.filter) &&
        i.name.toLowerCase().includes(ui.q.trim().toLowerCase()),
    )
    .sort((a, b) =>
      ui.sort === "name"
        ? a.name.localeCompare(b.name)
        : b.id.localeCompare(a.id),
    ),
);
const status = {
  accepted: "Принято",
  review: "На проверке",
  excluded: "Исключено",
};
function toggle(id) {
  ui.selected = ui.selected.includes(id)
    ? ui.selected.filter((i) => i !== id)
    : [...ui.selected, id];
}
function toggleAll() {
  const ids = visible.value.map((i) => i.id);
  ui.selected = ids.every((id) => ui.selected.includes(id))
    ? ui.selected.filter((id) => !ids.includes(id))
    : [...new Set([...ui.selected, ...ids])];
}
</script>
<template>
  <div class="page-heading">
    <div>
      <a class="back" href="#/library"
        ><Icon name="ChevronLeft" :size="16" />Библиотека</a
      >
      <h1>{{ c.name }}</h1>
      <p>
        {{ c.description || c.type }} · Обновлено {{ dateLabel(c.updated) }}
      </p>
    </div>
    <div class="heading-actions">
      <button class="secondary" @click="openDialog('manage', { c })">
        <Icon name="Settings2" />Коллекция</button
      ><button
        class="primary"
        :disabled="c.archived"
        @click="openDialog('import', { c })"
      >
        <Icon name="Upload" />Импортировать
      </button>
    </div>
  </div>
  <div v-if="c.archived" class="callout amber">
    Коллекция в архиве. Для продолжения работы верните её в библиотеку.<button
      class="text-btn"
      @click="
        c.archived = false;
        save();
      "
    >
      Восстановить
    </button>
  </div>
  <div class="tabs">
    <button
      v-for="t in ['Исходники', 'Наборы', 'Экспорты']"
      :aria-pressed="tab === t"
      :class="{ selected: tab === t }"
      @click="tab = t"
    >
      {{ t }}
    </button>
  </div>
  <template v-if="tab === 'Исходники'">
    <div class="toolbar">
      <label class="search-input"
        ><Icon name="Search" :size="17" /><input
          v-model="ui.q"
          placeholder="Поиск по имени файла"
          aria-label="Поиск по имени файла" /></label
      ><select v-model="ui.filter" aria-label="Фильтр состояний">
        <option value="Все">Все состояния</option>
        <option v-for="(name, key) in status" :value="key">
          {{ name }}
        </option></select
      ><select v-model="ui.sort" aria-label="Сортировка исходников">
        <option value="name">По имени</option>
        <option value="id">По идентификатору</option></select
      ><button
        class="secondary"
        @click="ui.size = ui.size === 'normal' ? 'large' : 'normal'"
      >
        <Icon name="LayoutGrid" />{{
          ui.size === "large" ? "Обычные" : "Крупные"
        }}
      </button>
    </div>
    <div v-if="items.length" class="selection">
      <label
        ><input
          type="checkbox"
          :checked="
            !!visible.length && visible.every((i) => ui.selected.includes(i.id))
          "
          @change="toggleAll"
        />
        Выбрать все по фильтру</label
      ><span>{{ ui.selected.length }} выбрано</span
      ><button
        v-if="ui.selected.length && !c.archived"
        class="text-btn"
        @click="openDialog('newset', { c, ids: [...ui.selected] })"
      >
        Создать набор</button
      ><button
        v-if="ui.selected.length && !c.archived"
        class="text-btn"
        @click="openDialog('trashimages', { ids: [...ui.selected], ui })"
      >
        В корзину
      </button>
    </div>
    <div
      v-if="visible.length"
      class="gallery-grid"
      :class="{ large: ui.size === 'large' }"
    >
      <article class="gallery-card" v-for="i in visible" :key="i.id">
        <a :href="'#/editor/' + i.id" class="thumb"
          ><Picture :src="i.url" :alt="i.name" /></a
        ><label class="check-overlay"
          ><input
            type="checkbox"
            :checked="ui.selected.includes(i.id)"
            :aria-label="'Выбрать ' + i.name"
            @change="toggle(i.id)"
        /></label>
        <div class="card-content">
          <a class="file-name" :href="'#/editor/' + i.id">{{ i.name }}</a>
          <div class="spread">
            <span :class="['pill', i.status]">{{ status[i.status] }}</span
            ><Icon v-if="i.locked" name="LockKeyhole" :size="15" />
          </div>
        </div>
      </article>
    </div>
    <div v-else class="empty">
      <Icon name="ImagePlus" :size="34" />
      <h3>
        {{ items.length ? "Кадры не найдены" : "В коллекции пока нет кадров" }}
      </h3>
      <button
        class="secondary"
        v-if="items.length"
        @click="
          ui.filter = 'Все';
          ui.q = '';
        "
      >
        Сбросить фильтры</button
      ><button
        v-else-if="!c.archived"
        class="primary"
        @click="openDialog('import', { c })"
      >
        Выбрать файлы
      </button>
    </div> </template
  ><Datasets
    v-else
    :key="tab"
    :page="tab === 'Наборы' ? 'datasets' : 'exports'"
    :scope="c.id"
  />
</template>
