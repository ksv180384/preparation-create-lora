<script setup lang="ts">
import { ArrowUpRight } from 'lucide-vue-next';
import type { RouteLocationRaw } from 'vue-router';
defineProps<{ links: { id: string; name: string; to: RouteLocationRaw }[] }>();
</script>
<template>
  <div
    v-if="links.length"
    class="frames"
  >
    <component :is="links.length > 1 ? 'details' : 'div'">
      <summary v-if="links.length > 1">Открыть на проверку ({{ links.length }})</summary>
      <p v-else>Открыть на проверку</p>
      <ul>
        <li
          v-for="link in links"
          :key="link.id"
        >
          <RouterLink :to="link.to"
            ><span>{{ link.name }}</span>
            <ArrowUpRight
              :size="14"
              aria-hidden="true"
          /></RouterLink>
        </li>
      </ul>
    </component>
  </div>
</template>
<style scoped>
.frames {
  margin-top: auto;
  padding-top: 10px;
  border-top: 1px solid var(--line);
  font-size: 0.82rem;
}
p,
ul {
  margin: 0;
}
p {
  color: var(--muted);
}
summary {
  cursor: pointer;
  font-weight: 600;
}
ul {
  padding: 0;
  list-style: none;
}
li {
  margin-top: 5px;
}
a {
  display: inline-flex;
  align-items: baseline;
  gap: 3px;
  max-width: 100%;
  color: #61437d;
  font-weight: 600;
  overflow-wrap: anywhere;
}
svg {
  flex: none;
  align-self: center;
}
</style>
