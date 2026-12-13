<script setup lang="ts">
import { ChevronDown, CircleHelp } from 'lucide-vue-next';
defineProps<{ title: string }>();
</script>
<template>
  <details class="context-hint">
    <summary>
      <CircleHelp
        :size="16"
        aria-hidden="true"
      />{{ title
      }}<ChevronDown
        :size="15"
        aria-hidden="true"
      />
    </summary>
    <div class="hint-copy"><slot /></div>
  </details>
</template>
<style scoped>
.context-hint {
  margin-block: 12px;
  color: var(--muted);
}
.context-hint > summary {
  display: flex;
  align-items: center;
  gap: 7px;
  width: fit-content;
  min-height: 36px;
  color: #59458d;
  list-style: none;
}
summary::-webkit-details-marker {
  display: none;
}
summary svg {
  flex: none;
}
details[open] > summary svg:last-child {
  transform: rotate(180deg);
}
.hint-copy {
  max-width: 70ch;
  padding: 5px 0 7px 23px;
  font-size: 0.9rem;
  line-height: 1.6;
}
</style>
