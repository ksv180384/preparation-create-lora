<script setup lang="ts">
import { computed } from 'vue';
import { ChevronRight, FolderOpen, Layers3, Search, SearchX } from 'lucide-vue-next';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import { profiles, universalProfile } from '../api/preparationProfiles';
import type { DraftListEntry } from '../api/drafts';

const props = defineProps<{ drafts: DraftListEntry[]; collection: string }>();
const search = defineModel<string>({ required: true });
const date = new Intl.DateTimeFormat('ru', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
});
function profileName(draft: DraftListEntry) {
  const id = draft.profile_id || universalProfile;
  return profiles.value.find((p) => p.id === id)?.family ?? id;
}
const groups = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('ru');
  const matches = props.drafts.filter((d) =>
    (d.name + ' ' + profileName(d)).toLocaleLowerCase('ru').includes(query),
  );
  return [
    { title: 'Наборы из нескольких кадров', rows: matches.filter((d) => d.items_count > 1) },
    { title: 'Наборы из одного кадра', rows: matches.filter((d) => d.items_count === 1) },
    { title: 'Пустые наборы', rows: matches.filter((d) => !d.items_count) },
  ].filter((group) => group.rows.length);
});
</script>
<template>
  <section
    class="catalog"
    aria-label="Список наборов"
  >
    <div class="catalog-tools">
      <label class="catalog-search">
        <Search
          :size="17"
          aria-hidden="true"
        />
        <input
          v-model="search"
          type="search"
          aria-label="Поиск по названию или профилю"
          placeholder="Поиск по названию или профилю"
        />
      </label>
      <RouterLink
        class="secondary"
        :to="{ name: 'exports', params: { collection } }"
        ><FolderOpen :size="16" />Готовые экспорты</RouterLink
      >
    </div>
    <section
      v-for="group in groups"
      :key="group.title"
      class="catalog-group"
    >
      <header>
        <h2>{{ group.title }}</h2>
        <span>{{ group.rows.length }}</span>
      </header>
      <p v-if="group.rows[0]?.items_count === 1">
        При подготовке отдельного кадра студия сохраняет его здесь. Кнопка «Собрать из готовых
        кадров» объединяет выбранные изображения и их описания в общий набор.
      </p>
      <div class="set-grid">
        <RouterLink
          v-for="d in group.rows"
          :key="d.id"
          :id="'set-card-' + d.id"
          class="set-card"
          :to="{ name: 'drafts', params: { collection }, query: { draft: d.id } }"
        >
          <div class="cover">
            <img
              v-if="d.cover_thumbnail_id"
              :src="'/api/media/' + d.cover_thumbnail_id"
              loading="lazy"
              alt=""
            />
            <Layers3
              v-else
              :size="24"
              aria-hidden="true"
            />
          </div>
          <div class="card-info">
            <strong>{{ d.name }}</strong>
            <span class="profile">{{ profileName(d) }}</span>
            <small v-if="d.items_count > 1">Кадров в наборе · {{ d.items_count }}</small>
            <time
              v-if="d.updated_at"
              :datetime="d.updated_at"
              :title="'Последнее изменение · ' + date.format(new Date(d.updated_at))"
              >{{ date.format(new Date(d.updated_at)) }}</time
            >
          </div>
          <ChevronRight
            class="open-icon"
            :size="16"
            aria-hidden="true"
          />
        </RouterLink>
      </div>
    </section>
    <EmptyState
      v-if="!groups.length"
      :icon="SearchX"
      title="По этому запросу нет наборов"
    >
      <button
        type="button"
        class="secondary"
        @click="search = ''"
      >
        Сбросить поиск
      </button>
    </EmptyState>
  </section>
</template>
<style scoped>
.catalog-tools,
.catalog-group header,
.catalog-search,
.set-card {
  display: flex;
  align-items: center;
}
.catalog-tools {
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 22px;
}
.catalog-search {
  position: relative;
  flex: 0 1 370px;
  color: var(--muted);
}
.catalog-search svg {
  position: absolute;
  left: 12px;
  pointer-events: none;
}
.catalog-search input {
  width: 100%;
  padding: 9px 12px 9px 38px;
  min-height: 38px;
}
.catalog-group + .catalog-group {
  margin-top: 24px;
}
.catalog-group header {
  gap: 9px;
  margin: 0 0 6px;
}
.catalog-group h2 {
  margin: 0;
  font-size: 1.04rem;
  line-height: 1.35;
}
.catalog-group header span {
  border-radius: 8px;
  background: var(--pale);
  color: var(--accent);
  padding: 2px 8px;
  font-variant-numeric: tabular-nums;
  font-size: 0.81rem;
}
.catalog-group p {
  margin: 0 0 12px;
  font-size: 0.85rem;
  color: var(--muted);
}
.set-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 255px), 1fr));
  gap: 10px;
  margin-top: 12px;
}
.set-card {
  gap: 12px;
  min-width: 0;
  padding: 10px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: white;
  color: var(--ink);
  text-decoration: none;
}
.set-card:hover,
.set-card:focus-visible {
  border-color: #ad92c5;
  background: #fcfaff;
  box-shadow: 0 3px 12px #3624490e;
}
.cover {
  width: 68px;
  height: 80px;
  border-radius: 7px;
  flex: none;
  display: grid;
  place-items: center;
  overflow: hidden;
  background: #f0ebf4;
  color: #785b8f;
}
.cover img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.card-info {
  min-width: 0;
  flex: 1;
  display: grid;
  gap: 4px;
}
.card-info strong {
  font-size: 0.92rem;
  line-height: 1.3;
  overflow-wrap: anywhere;
}
.profile {
  font-size: 0.81rem;
  color: #654883;
  font-weight: 600;
  overflow-wrap: anywhere;
}
.card-info small,
.card-info time,
.open-icon {
  font-size: 0.75rem;
  color: var(--muted);
}
.open-icon {
  flex: none;
}
@media (max-width: 520px) {
  .catalog-tools {
    gap: 8px;
    margin-bottom: 18px;
  }
  .catalog-search {
    flex: 1 1 100%;
  }
}
</style>
