<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { apiData } from '../../../shared/api/apiData';
import SelectAllCheckbox from '../../../shared/ui/SelectAllCheckbox.vue';
import type { Asset, Filters } from '../api/images';
const props = defineProps<{
  collection: string;
  filters: Filters;
  items: Asset[];
  more: boolean;
}>();
const selected = defineModel<string[]>({ required: true });
const available = ref<string[]>([]),
  error = ref('');
const selectedSet = computed(() => new Set(selected.value));
const count = computed(() =>
  available.value.reduce((n, id) => n + Number(selectedSet.value.has(id)), 0),
);
let sequence = 0;
async function refresh() {
  const request = ++sequence;
  error.value = '';
  available.value = [];
  if (!props.more) {
    available.value = props.items.map((row) => row.id);
    return;
  }
  const query = new URLSearchParams(Object.entries(props.filters).filter(([, v]) => v));
  try {
    const ids = await apiData<string[]>('collections/' + props.collection + '/images/ids?' + query);
    if (request === sequence) {
      available.value = ids;
    }
  } catch {
    if (request === sequence) {
      error.value = 'Не удалось получить список кадров.';
    }
  }
}
watch(() => [props.items, props.more, props.filters, props.collection], refresh, {
  immediate: true,
});
function toggle(checked: boolean) {
  const matches = new Set(available.value);
  selected.value = checked
    ? [...new Set([...selected.value, ...matches])]
    : selected.value.filter((id) => !matches.has(id));
}
</script>
<template>
  <SelectAllCheckbox
    :total="available.length"
    :selected-count="count"
    show-total
    @change="toggle"
  />
  <span
    v-if="error"
    role="alert"
    >{{ error }}
    <button
      type="button"
      class="secondary"
      @click="refresh"
    >
      Повторить
    </button></span
  >
</template>
