<script setup lang="ts">
import { Download, Images, Layers3, Settings2, Upload } from 'lucide-vue-next';
import { useRoute } from 'vue-router';
import { savedQuery } from '../api/galleryLocation';
defineProps<{ collection: string }>();
const route = useRoute();
const links = [
  { name: 'gallery', label: 'Исходники', icon: Images },
  { name: 'import', label: 'Импорт', icon: Upload },
  { name: 'drafts', label: 'Наборы', icon: Layers3 },
  { name: 'exports', label: 'Экспорты', icon: Download },
  { name: 'lmstudio', label: 'Модельные сервисы', icon: Settings2 },
];
</script>
<template>
  <nav
    class="collection-nav"
    :class="{ compact: route.name === 'gallery' }"
    aria-label="Разделы коллекции"
  >
    <RouterLink
      v-for="link in links"
      :key="link.name"
      :to="{
        name: link.name,
        params: { collection },
        query: link.name === 'gallery' ? savedQuery(collection) : undefined,
      }"
      :class="{
        current: route.name === link.name || (route.name === 'viewer' && link.name === 'gallery'),
      }"
    >
      <component
        :is="link.icon"
        :size="16"
        aria-hidden="true"
      />{{ link.label }}
    </RouterLink>
  </nav>
</template>
<style scoped>
.collection-nav {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  padding-bottom: 15px;
  border-bottom: 1px solid var(--line);
  margin-bottom: 24px;
}
.collection-nav a {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 8px 11px;
  border-radius: 7px;
  color: var(--muted);
  font-size: 0.85rem;
  font-weight: 580;
}
.collection-nav a:hover,
.collection-nav .current {
  background: var(--pale);
  color: #60449f;
}
@media (max-width: 640px) {
  .collection-nav {
    gap: 2px;
    margin-bottom: 18px;
  }
  .collection-nav a {
    padding-inline: 8px;
  }
}
.collection-nav.compact {
  padding-bottom: 6px;
  margin-bottom: 12px;
}
@media (max-width: 640px) {
  .collection-nav.compact {
    flex-wrap: nowrap;
    overflow-x: auto;
  }
  .collection-nav.compact a {
    flex: none;
  }
}
</style>
