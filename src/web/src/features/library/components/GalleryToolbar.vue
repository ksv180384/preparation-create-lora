<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { computed, ref, watch } from 'vue';
import { Scan, EyeOff, Search, RefreshCw, SlidersHorizontal } from 'lucide-vue-next';
import { processingLabels, type Filters } from '../api/images';
const props = defineProps<{ filters: Filters; busy: boolean }>();
const emit = defineEmits<{
  update: [key: keyof Filters, value: string];
  refresh: [];
  clearFilters: [];
}>();
const tileWidth = defineModel<number>('tileWidth', { required: true });
const showFrames = defineModel<boolean>('showFrames', { required: true });
const search = ref(props.filters.q);
watch(
  () => props.filters.q,
  (value) => {
    search.value = value;
  },
);
const filterCount = computed(
  () => [props.filters.processing, props.filters.caption].filter(Boolean).length,
);
const expanded = ref(filterCount.value > 0);
function changed(key: keyof Filters, event: Event) {
  emit('update', key, (event.target as HTMLSelectElement).value);
}
</script>
<template>
  <div class="gallery-controls">
    <div class="control-row">
      <div
        class="segmented"
        role="group"
        aria-label="Состояние изображений"
      >
        <button
          type="button"
          :aria-pressed="filters.state !== 'trash'"
          @click="emit('update', 'state', 'active')"
        >
          Исходники
        </button>
        <button
          type="button"
          :aria-pressed="filters.state === 'trash'"
          @click="emit('update', 'state', 'trash')"
        >
          Корзина
        </button>
      </div>
      <form
        class="gallery-search"
        role="search"
        @submit.prevent="emit('update', 'q', search)"
      >
        <input
          v-model="search"
          type="search"
          placeholder="Поиск по имени"
          aria-label="Поиск по имени"
        />
        <button
          type="submit"
          class="search-submit"
          aria-label="Найти"
          title="Найти"
        >
          <Search :size="16" />
        </button>
      </form>
      <slot />
      <button
        type="button"
        class="filter-button secondary"
        :aria-expanded="expanded"
        aria-controls="gallery-filter-fields"
        @click="expanded = !expanded"
      >
        <SlidersHorizontal :size="15" />Фильтры <span v-if="filterCount">({{ filterCount }})</span>
      </button>
      <button
        v-if="filters.state !== 'trash'"
        type="button"
        class="filter-button secondary"
        :aria-pressed="showFrames"
        title="Сплошная линия показывает сохранённую обрезку, пунктир — начальную рамку."
        @click="showFrames = !showFrames"
      >
        <component
          :is="showFrames ? Scan : EyeOff"
          :size="16"
        />{{ showFrames ? 'Скрыть рамки' : 'Показать рамки' }}
      </button>
      <button
        type="button"
        class="refresh-button secondary"
        :disabled="busy"
        aria-label="Обновить"
        title="Обновить"
        @click="emit('refresh')"
      >
        <RefreshCw :size="16" />
      </button>
    </div>
    <div
      v-show="expanded"
      id="gallery-filter-fields"
      class="filter-fields"
    >
      <label
        >Размер карточек
        <AppSelect v-model.number="tileWidth">
          <option :value="150">Маленькие</option>
          <option :value="195">Средние</option>
          <option :value="260">Крупные</option>
        </AppSelect></label
      >
      <label
        >Сортировка
        <AppSelect
          :model-value="filters.sort"
          @change="changed('sort', $event)"
        >
          <option value="newest">Сначала новые</option>
          <option value="oldest">Сначала старые</option>
          <option value="name">Имя</option>
          <option value="size">Размер</option>
        </AppSelect></label
      >
      <label
        >Обработка
        <AppSelect
          :model-value="filters.processing"
          @change="changed('processing', $event)"
        >
          <option value="">Все</option>
          <option
            v-for="(label, key) in processingLabels"
            :key="key"
            :value="key"
          >
            {{ label }}
          </option>
        </AppSelect></label
      >
      <label class="caption-filter"
        >Подпись
        <AppSelect
          :model-value="filters.caption"
          @change="changed('caption', $event)"
        >
          <option value="">Все</option>
          <option value="with">Есть</option>
          <option value="without">Нет</option>
          <option value="needs_review">Нужно сверить описание</option>
        </AppSelect></label
      >
      <button
        v-if="filterCount"
        class="secondary"
        type="button"
        @click="emit('clearFilters')"
      >
        Сбросить фильтры
      </button>
    </div>
  </div>
</template>
<style scoped>
.gallery-controls {
  padding: 8px;
  margin-bottom: 8px;
  border: 1px solid var(--line);
  border-radius: 11px;
  background: white;
}
.control-row,
.filter-fields {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.gallery-search {
  position: relative;
  flex: 1 1 145px;
  margin: 0;
}
.gallery-search input {
  width: 100%;
  height: 34px;
  min-height: 0;
  padding: 4px 36px 4px 10px;
}
.search-submit {
  position: absolute;
  inset: 1px 1px 1px auto;
  width: 32px;
  display: grid;
  place-items: center;
  min-height: 0;
  padding: 0;
  color: var(--muted);
}
.control-row .secondary {
  min-height: 34px;
  height: 34px;
  padding: 0 10px;
}
.control-row .refresh-button {
  width: 34px;
  padding: 0;
  justify-content: center;
}
.filter-fields {
  align-items: end;
  border-top: 1px solid var(--line);
  padding-top: 10px;
  margin-top: 8px;
}
.filter-fields label {
  flex: 1 1 130px;
  min-width: 0;
}
.filter-fields select {
  width: 100%;
}
.filter-fields .caption-filter {
  flex: 1.4 1 205px;
}
@media (max-width: 620px) {
  .gallery-search {
    order: 1;
    flex-basis: 100%;
  }
  .filter-button {
    margin-left: auto;
  }
}
</style>
