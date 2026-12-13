<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { computed, ref, watch } from 'vue';
import { apiData, createOnce, errorText } from '../../../shared/api/apiData';
const props = defineProps<{
  draft: string;
  version: number;
  items: { id: string; name: string; included: boolean }[];
  dirty: boolean;
}>();
const mode = ref('missing'),
  selected = ref<string[]>([]),
  replace = ref(false),
  message = ref(''),
  busy = ref(false);
type Preview = { rows: { selected: boolean; locked: boolean; item_id: string }[]; jobs: string[] };
const preview = ref<Preview | null>(null);
const names = computed(() => new Map(props.items.map((i) => [i.id, i.name])));
watch(
  () => [mode.value, ...selected.value, replace.value, props.version, props.draft],
  () => {
    preview.value = null;
    message.value = '';
  },
);
async function run(submit: boolean) {
  busy.value = true;
  message.value = '';
  try {
    const data = {
      mode: mode.value,
      expected_version: props.version,
      ...(mode.value === 'selected_replace'
        ? { item_ids: selected.value, replace_locked: replace.value }
        : {}),
    };
    const path = 'drafts/' + props.draft + '/captions/';
    if (submit) {
      const r = await createOnce<Preview>(path + 'generate', data);
      message.value = 'Заданий создано: ' + r.jobs.length;
      preview.value = null;
    } else {
      preview.value = await apiData<Preview>(path + 'preview', 'POST', data);
    }
  } catch (e) {
    message.value = errorText(e);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <section class="caption-batch">
    <h3>Описания включённых кадров</h3>
    <p>
      При экспорте каждый кадр получит TXT-файл с описанием. Чтобы заполнить описания через LM
      Studio, выберите кадры и проверьте список.
    </p>
    <label
      >Для каких кадров создать описания<AppSelect v-model="mode">
        <option value="missing">Без описания</option>
        <option value="automatic_only">С автоматически созданным описанием</option>
        <option value="selected_replace">Выбрать вручную</option>
      </AppSelect></label
    >
    <div
      v-if="mode === 'selected_replace'"
      class="choices"
    >
      <label
        v-for="i in items.filter((i) => i.included)"
        :key="i.id"
        class="field"
        ><input
          v-model="selected"
          type="checkbox"
          :value="i.id"
        />{{ i.name }}</label
      ><label
        ><input
          v-model="replace"
          type="checkbox"
        />Разрешаю заменить защищённые подписи выбранных кадров</label
      >
    </div>
    <button
      class="secondary"
      :disabled="busy || dirty"
      @click="run(false)"
    >
      Показать список кадров
    </button>
    <div
      v-if="preview"
      class="preview"
    >
      <strong v-if="preview.rows.length"
        >Выбрано для генерации · {{ preview.rows.filter((r) => r.selected).length }}</strong
      >
      <p v-else>Включённых кадров для этого режима нет.</p>
      <ul v-if="preview.rows.length">
        <li
          v-for="row in preview.rows"
          :key="row.item_id"
        >
          {{ names.get(row.item_id) }}
          <span v-if="row.locked">
            ·
            {{
              row.selected ? 'замена защищённого описания' : 'защищённое описание будет пропущено'
            }}</span
          >
        </li>
      </ul>
      <button
        class="primary"
        :disabled="busy || dirty || !preview.rows.some((r) => r.selected)"
        @click="run(true)"
      >
        Создать описания
      </button>
    </div>
    <p role="status">{{ message }}</p>
  </section>
</template>
<style scoped>
.caption-batch {
  display: grid;
  justify-items: start;
  gap: 12px;
}
h3,
p {
  margin: 0;
}
h3 {
  font-size: 1.05rem;
}
p {
  max-width: 70ch;
  font-size: 0.9rem;
  color: var(--muted);
}
.caption-batch > label {
  display: grid;
  gap: 6px;
  font-size: 0.86rem;
  font-weight: 600;
}
.choices {
  display: grid;
  gap: 6px;
  max-height: 22rem;
  overflow: auto;
  max-width: 100%;
  padding: 10px;
}
.choices label {
  display: flex;
  align-items: center;
  gap: 7px;
  overflow-wrap: anywhere;
  font-size: 0.86rem;
}
.preview {
  width: 100%;
  padding: 14px;
  background: #f7f5fa;
  border-radius: 10px;
  overflow-wrap: anywhere;
}
.preview ul {
  padding-inline-start: 20px;
  max-height: 17rem;
  overflow: auto;
}
</style>
