<script setup lang="ts">
import { computed, ref } from 'vue';
import { ChevronDown, ChevronUp } from 'lucide-vue-next';
const props = defineProps<{ rows: [string, number][]; limit?: number; total?: number }>();
const expanded = ref(false);
const visible = computed(() =>
  expanded.value || !props.limit ? props.rows : props.rows.slice(0, props.limit),
);
</script>
<template>
  <dl class="counts">
    <div
      v-for="[label, count] in visible"
      :key="label"
      :class="{ meter: total }"
      :style="total ? { '--portion': (count / total) * 100 + '%' } : undefined"
    >
      <dt>{{ label }}</dt>
      <dd>{{ count.toLocaleString('ru-RU') }}</dd>
    </div>
  </dl>
  <button
    v-if="limit && rows.length > limit"
    type="button"
    class="more"
    :aria-expanded="expanded"
    @click="expanded = !expanded"
  >
    {{ expanded ? 'Свернуть список' : 'Показать все (' + rows.length + ')'
    }}<component
      :is="expanded ? ChevronUp : ChevronDown"
      :size="15"
      aria-hidden="true"
    />
  </button>
</template>
<style scoped>
.counts,
dd {
  margin: 0;
}
.counts {
  display: grid;
  gap: 9px;
}
.counts > div {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: baseline;
  gap: 4px 12px;
  font-size: 0.88rem;
}
dt {
  overflow-wrap: anywhere;
}
dd {
  color: #352c41;
  font-variant-numeric: tabular-nums;
  font-weight: 680;
}
.meter::after {
  content: '';
  grid-column: 1 / -1;
  height: 4px;
  background: linear-gradient(to right, #967ab1 var(--portion), #f2eef5 var(--portion));
  border-radius: 4px;
}
.more {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 0;
  align-self: flex-start;
  color: #61437d;
  background: transparent;
  border: 0;
  font: inherit;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
}
.more:hover {
  text-decoration: underline;
}
</style>
