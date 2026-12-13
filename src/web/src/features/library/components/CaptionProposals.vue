<script setup lang="ts">
import { ref, watch } from 'vue';
import { apiData, errorText } from '../../../shared/api/apiData';
const props = defineProps<{
  draft: string;
  item: string;
  version: number;
  dirty: boolean;
  active: boolean;
  refreshKey: number;
}>();
const emit = defineEmits<{ changed: [] }>();
type Result = { active: string | null; version: number; proposals: { id: string; text: string }[] };
const data = ref<Result | null>(null),
  message = ref(''),
  busy = ref(false);
const path = () => 'drafts/' + props.draft + '/items/' + props.item + '/proposals';
let request = 0;
async function load() {
  const seq = ++request;
  try {
    const result = await apiData<Result>(path());
    if (seq === request) {
      data.value = result;
      message.value = '';
    }
  } catch (e) {
    if (seq === request) {
      message.value = errorText(e);
    }
  }
}
watch(
  () => [props.item, props.version, props.active, props.refreshKey],
  () => {
    if (props.active) {
      void load();
    }
  },
  { immediate: true },
);
async function resolve(id: string, decision: string) {
  if (!data.value) {
    return;
  }
  busy.value = true;
  try {
    await apiData(path() + '/' + id, 'POST', { expected_version: data.value.version, decision });
    await load();
    emit('changed');
  } catch (e) {
    message.value = errorText(e);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <section class="proposals">
    <h3>Предложенные описания</h3>
    <p v-if="data?.proposals.length && data.active">
      <strong>Текущее описание</strong>{{ data.active }}
    </p>
    <p v-if="data && !data.proposals.length">Новых предложений нет.</p>
    <article
      v-for="p in data?.proposals"
      :key="p.id"
    >
      <p>{{ p.text }}</p>
      <button
        class="secondary"
        :disabled="dirty || busy"
        @click="resolve(p.id, 'apply')"
      >
        Применить этот текст</button
      ><button
        class="secondary"
        :disabled="dirty || busy"
        @click="resolve(p.id, 'dismiss')"
      >
        Отклонить
      </button>
    </article>
    <p
      v-if="message"
      role="alert"
    >
      {{ message }}
    </p>
  </section>
</template>
<style scoped>
.proposals p {
  margin: 6px 0;
  font-size: 0.85rem;
  line-height: 1.5;
  overflow-wrap: anywhere;
}
.proposals strong {
  display: block;
}
.proposals article {
  margin-top: 8px;
  padding: 10px;
  border: 1px solid var(--line);
  border-radius: 8px;
}
.proposals article button {
  margin: 3px 4px 0 0;
}
</style>
