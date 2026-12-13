<script setup>
import { ref, computed } from "vue";
import {
  db,
  active,
  imagesOf,
  reviewImages,
  fmt,
  dateLabel,
  go,
  openDialog,
  coverOf,
  save,
} from "./store";
const tab = ref("Все"),
  layout = ref("grid"),
  sort = ref("recent");
const counts = computed(() => ({
  Все: active.value.length,
  Избранные: active.value.filter((c) => c.favorite).length,
  Архив: db.collections.filter((c) => c.archived && !c.deleted).length,
}));
const metrics = computed(() => [
  {
    label: "Коллекции",
    n: active.value.length,
    icon: "Folder",
    color: "violet",
  },
  {
    label: "Изображения",
    n: active.value.reduce((n, c) => n + imagesOf(c.id).length, 0),
    icon: "Images",
    color: "blue",
  },
  {
    label: "На проверке",
    n: reviewImages.value.length,
    icon: "ScanLine",
    color: "orange",
  },
  {
    label: "Наборы данных",
    n: db.sets.filter(
      (s) => !s.deleted && active.value.some((c) => c.id === s.collection),
    ).length,
    icon: "Layers3",
    color: "green",
  },
]);
const cards = computed(() => {
  const items =
    tab.value === "Архив"
      ? db.collections.filter((c) => c.archived && !c.deleted)
      : active.value.filter((c) => tab.value !== "Избранные" || c.favorite);
  return [...items].sort((a, b) =>
    sort.value === "name"
      ? a.name.localeCompare(b.name, "ru")
      : sort.value === "count"
        ? imagesOf(b.id).length - imagesOf(a.id).length
        : b.updated.localeCompare(a.updated),
  );
});
function favorite(c) {
  c.favorite = !c.favorite;
  save();
}
</script>
<template>
  <section class="hero">
    <div class="hero-grid"></div>
    <img class="hero-art" src="assets/stack.svg" alt="" />
    <div class="hero-copy">
      <h1>Библиотека коллекций</h1>
      <p>Ваши изображения, персонажи и стили для подготовки LoRA.</p>
      <button class="hero-button" @click="openDialog('collection')">
        <Icon name="Plus" :size="17" />Создать коллекцию
      </button>
    </div>
  </section>
  <div class="metrics">
    <div v-for="m in metrics" :key="m.label" class="metric">
      <span :class="['metric-icon', m.color]"
        ><Icon :name="m.icon" :size="22"
      /></span>
      <div>
        <strong>{{ fmt(m.n) }}</strong
        ><span>{{ m.label }}</span>
      </div>
    </div>
  </div>
  <section aria-labelledby="my-collections">
    <div class="section-heading">
      <div class="title-line">
        <h2 id="my-collections">Мои коллекции</h2>
        <span class="count">{{ cards.length }}</span>
      </div>
      <div class="view-tools">
        <label class="sorter"
          ><Icon name="ArrowDownUp" :size="15" /><select
            v-model="sort"
            aria-label="Сортировка коллекций"
          >
            <option value="recent">Сначала новые</option>
            <option value="name">По названию</option>
            <option value="count">По числу кадров</option></select
          ><Icon name="ChevronDown" :size="13"
        /></label>
        <div class="segmented">
          <button
            aria-label="Сетка"
            :aria-pressed="layout === 'grid'"
            @click="layout = 'grid'"
          >
            <Icon name="LayoutGrid" :size="17" /></button
          ><button
            aria-label="Список"
            :aria-pressed="layout === 'list'"
            @click="layout = 'list'"
          >
            <Icon name="List" :size="18" />
          </button>
        </div>
      </div>
    </div>
    <div class="tabs library-tabs">
      <button
        v-for="t in Object.keys(counts)"
        :key="t"
        :class="{ selected: tab === t }"
        @click="tab = t"
      >
        <Icon
          v-if="t !== 'Все'"
          :name="t === 'Архив' ? 'Archive' : 'Star'"
          :size="15"
        />{{ t === "Все" ? "Все коллекции" : t }}
      </button>
    </div>
    <div
      v-if="cards.length"
      class="collection-grid"
      :class="{ rows: layout === 'list' }"
    >
      <article v-for="c in cards" :key="c.id" class="collection-card">
        <a
          class="cover-link"
          :href="'#/collection/' + c.id"
          :aria-label="'Открыть коллекцию ' + c.name"
          ><Picture :src="coverOf(c)" :alt="c.name"
        /></a>
        <button
          class="favorite"
          :class="{ on: c.favorite }"
          :aria-label="c.favorite ? 'Убрать из избранного' : 'В избранное'"
          :aria-pressed="!!c.favorite"
          @click="favorite(c)"
        >
          <Icon name="Star" :size="16" />
        </button>
        <div class="card-content">
          <div class="card-title">
            <a :href="'#/collection/' + c.id">{{ c.name }}</a
            ><button
              class="mini-btn"
              :aria-label="'Действия с коллекцией ' + c.name"
              @click="openDialog('manage', { c })"
            >
              <Icon name="Ellipsis" :size="19" />
            </button>
          </div>
          <div class="card-meta">
            <span
              class="type-chip"
              :class="{
                art: c.type === 'Иллюстрации',
                mixed: c.type === 'Смешанные',
              }"
              ><Icon
                :name="
                  c.type === 'Фото'
                    ? 'Aperture'
                    : c.type === 'Иллюстрации'
                      ? 'Palette'
                      : 'Shapes'
                "
                :size="12"
              />{{ c.type }}</span
            ><span
              ><Icon name="Images" :size="14" />{{
                imagesOf(c.id).length
              }}
              изобр.</span
            ><span
              class="card-date"
              :title="'Обновлено ' + dateLabel(c.updated)"
              >{{ dateLabel(c.updated) }}</span
            >
          </div>
        </div>
      </article>
    </div>
    <div v-else class="empty">
      <Icon
        :name="
          tab === 'Архив'
            ? 'Archive'
            : tab === 'Избранные'
              ? 'Star'
              : 'FolderPlus'
        "
        :size="32"
      />
      <h3>
        {{
          tab === "Архив"
            ? "Архив пуст"
            : tab === "Избранные"
              ? "Пока нет избранных коллекций"
              : "Создайте первую коллекцию"
        }}
      </h3>
      <p>
        {{
          tab === "Избранные"
            ? "Добавьте коллекцию в избранное звёздочкой на обложке."
            : tab === "Архив"
              ? "Здесь появятся архивированные коллекции."
              : "Добавьте изображения, чтобы начать подготовку набора."
        }}
      </p>
      <button
        v-if="tab === 'Все'"
        class="primary"
        @click="openDialog('collection')"
      >
        Создать коллекцию
      </button>
    </div>
  </section>
  <section v-if="db.jobs.length" aria-labelledby="recent-tasks">
    <div class="section-heading">
      <h2 id="recent-tasks">Последние задачи</h2>
      <a href="#/tasks" class="text-btn">Все задачи</a>
    </div>
    <div class="panel rows-panel">
      <a
        v-for="j in db.jobs.slice(0, 3)"
        :key="j.id"
        class="data-row"
        href="#/tasks"
        ><span
          class="metric-icon"
          :class="j.status === 'done' ? 'green' : 'violet'"
          ><Icon :name="j.title.includes('Импорт') ? 'Upload' : 'ScanLine'"
        /></span>
        <div class="row-main">
          <h3>{{ j.title }}</h3>
          <small
            >{{ db.collections.find((c) => c.id === j.collection)?.name }} ·
            {{ j.stage }}</small
          >
        </div>
        <span
          class="pill"
          :class="j.status === 'done' ? 'accepted' : 'purple'"
          >{{
            {
              done: "Завершено",
              paused: "На паузе",
              running: "В работе",
              partial: "С ошибками",
              canceled: "Отменено",
            }[j.status]
          }}</span
        ></a
      >
    </div>
  </section>
</template>
