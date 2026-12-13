<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { BadgeCheck, CircleAlert, ClipboardCheck, Download } from 'lucide-vue-next';
import ContextHint from '../../../shared/ui/ContextHint.vue';
import { apiData } from '../../../shared/api/apiData';

const props = defineProps<{
  draft: string;
  version: number;
  dirty: boolean;
  items: { id: string; name: string; included: boolean }[];
}>();
const emit = defineEmits<{
  published: [id: string, download: boolean];
  editFrame: [id: string];
  frames: [];
}>();
type Result = {
  hash: string;
  ready: boolean;
  errors: { code: string; message_ru: string; item_id?: string }[];
  warnings: string[];
};
const result = ref<Result>();
const action = ref<'check' | 'publish'>();
const confirmed = ref(false);
const error = ref('');
const included = computed(() => props.items.filter((item) => item.included).length);
let generation = 0;
watch(
  () => [props.version, props.dirty],
  () => {
    generation++;
    result.value = undefined;
    confirmed.value = false;
    error.value = '';
  },
);
const problems = computed(() => {
  const names = new Map(props.items.map((item) => [item.id, item.name]));
  const groups = new Map<string, { id?: string; title: string; reasons: string[] }>();
  for (const problem of result.value?.errors ?? []) {
    const key = problem.item_id ?? '';
    const group = groups.get(key) ?? {
      id: problem.item_id,
      title: names.get(key) ?? 'Набор',
      reasons: [] as string[],
    };
    group.reasons.push(problem.message_ru ?? 'Не удалось проверить готовность набора.');
    groups.set(key, group);
  }
  return [...groups.values()];
});
async function check() {
  if (action.value || props.dirty) {
    return;
  }
  const current = generation;
  action.value = 'check';
  error.value = '';
  confirmed.value = false;
  result.value = undefined;
  try {
    const data = await apiData<Result>('drafts/' + props.draft + '/preflight', 'POST', {
      expected_version: props.version,
      unsaved_edits: props.dirty,
    });
    if (generation === current) {
      result.value = data;
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось проверить набор.';
  } finally {
    action.value = undefined;
  }
}
async function publish(download: boolean) {
  if (
    !result.value?.ready ||
    action.value ||
    props.dirty ||
    (result.value.warnings.length && !confirmed.value)
  ) {
    return;
  }
  action.value = 'publish';
  error.value = '';
  try {
    const data = await apiData<{ id: string }>('drafts/' + props.draft + '/publish', 'POST', {
      expected_version: props.version,
      hash: result.value.hash,
      unsaved_edits: props.dirty,
      confirmed_warnings: result.value.warnings,
    });
    result.value = undefined;
    confirmed.value = false;
    emit('published', data.id, download);
  } catch (e) {
    result.value = undefined;
    error.value = e instanceof Error ? e.message : 'Не удалось опубликовать набор.';
  } finally {
    action.value = undefined;
  }
}
</script>
<template>
  <section
    class="publish-box"
    aria-label="Публикация текущего набора"
  >
    <div class="publish-header">
      <span class="symbol"
        ><ClipboardCheck
          :size="21"
          aria-hidden="true"
      /></span>
      <div class="title">
        <h3>Опубликовать набор</h3>
        <p>
          Проверим изображения и подписи включённых кадров. В ZIP войдут пары PNG и TXT для
          обучения.
        </p>
      </div>
      <button
        v-if="!result?.ready && included"
        type="button"
        class="primary"
        :disabled="!!action || dirty"
        @click="check"
      >
        {{ action === 'check' ? 'Проверяем…' : 'Проверить набор' }}
      </button>
      <button
        v-else-if="!included"
        type="button"
        class="secondary"
        @click="emit('frames')"
      >
        Выбрать кадры
      </button>
    </div>
    <p v-if="dirty">Сохраните правки перед проверкой.</p>
    <p v-if="!included">Для публикации включите хотя бы один кадр в состав набора.</p>
    <ContextHint title="Что сохраняется в версии?"
      >Публикация фиксирует состав набора, обработку кадров и их подписи. Версию можно скачать снова
      или открыть как отдельный черновик.</ContextHint
    >
    <div
      v-if="result"
      class="check"
      :class="{ ready: result.ready }"
    >
      <strong role="status"
        ><component
          :is="result.ready ? BadgeCheck : CircleAlert"
          :size="18"
          aria-hidden="true"
        />{{
          result.ready ? 'Набор готов к публикации' : 'Перед публикацией нужно исправить'
        }}</strong
      >
      <ul v-if="problems.length">
        <li
          v-for="group in problems"
          :key="group.id ?? 'set'"
        >
          <button
            v-if="group.id"
            type="button"
            class="frame-link"
            @click="emit('editFrame', group.id)"
          >
            {{ group.title }}
          </button>
          <span>{{ group.reasons.join(' · ') }}</span>
        </li>
      </ul>
      <template v-if="result.ready">
        <label
          v-if="result.warnings.length"
          class="warning"
          ><input
            v-model="confirmed"
            type="checkbox"
          />
          <span>{{
            result.warnings.includes('UNVERIFIED_TRAINER')
              ? 'Я сверю параметры с настройками тренера перед обучением.'
              : 'Подтверждаю предупреждения проверки.'
          }}</span>
        </label>
        <div class="publish-actions">
          <button
            type="button"
            class="primary"
            :disabled="!!action || dirty || (!!result.warnings.length && !confirmed)"
            @click="publish(true)"
          >
            <Download :size="16" />Опубликовать и скачать ZIP
          </button>
          <button
            type="button"
            class="secondary"
            :disabled="!!action || dirty || (!!result.warnings.length && !confirmed)"
            @click="publish(false)"
          >
            Опубликовать версию
          </button>
        </div>
      </template>
    </div>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
  </section>
</template>
<style scoped>
.publish-box {
  min-width: 0;
  padding: clamp(14px, 2vw, 21px);
  border: 1px solid #ded5e8;
  border-radius: 12px;
  background: linear-gradient(115deg, #f8f4fc, white 78%);
}
.publish-header,
.publish-actions,
.check strong,
.warning {
  display: flex;
  align-items: center;
  gap: 10px;
}
.publish-header,
.publish-actions {
  flex-wrap: wrap;
}
.symbol {
  width: 39px;
  height: 39px;
  display: grid;
  place-items: center;
  flex: none;
  border-radius: 11px;
  background: #ece3f5;
  color: #69438a;
}
.title {
  flex: 1 1 240px;
  min-width: 0;
}
h3 {
  font-size: 1.04rem;
  margin: 0;
}
p,
.check li,
.warning {
  font-size: 0.87rem;
  line-height: 1.5;
  color: var(--muted);
}
p {
  margin: 4px 0 0;
}
:deep(.context-hint) {
  font-size: 0.84rem;
  margin: 8px 0 0;
}
.check {
  border-top: 1px solid var(--line);
  margin-top: 12px;
  padding-top: 14px;
}
.check strong {
  font-size: 0.93rem;
  color: #885c22;
}
.check.ready strong {
  color: #32654a;
}
.warning {
  margin: 10px 0 14px;
  cursor: pointer;
  align-items: baseline;
}
ul {
  list-style: none;
  padding: 0;
  margin: 10px 0 0;
}
li {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 3px 12px;
  padding: 5px 0;
  overflow-wrap: anywhere;
}
.frame-link {
  color: #634391;
  text-decoration: underline;
  text-underline-offset: 2px;
  padding: 0;
  min-height: 28px;
}
.publish-actions {
  margin-top: 10px;
}
</style>
