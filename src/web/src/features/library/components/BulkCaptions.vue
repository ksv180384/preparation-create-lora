<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  ArrowRight,
  GalleryHorizontalEnd,
  Images,
  ListChecks,
  LockKeyhole,
  Search,
  Undo2,
} from 'lucide-vue-next';
import { openSession } from '../../../shared/api/session';
import ContextHint from '../../../shared/ui/ContextHint.vue';
import {
  changeCaptions,
  previewCaptions,
  type CaptionBatch,
  type Replacement,
} from '../api/captionBatches';
import type { Filters } from '../api/images';
import CaptionReplacementResults from './CaptionReplacementResults.vue';
import CollectionToolPanel from './CollectionToolPanel.vue';

const props = defineProps<{
  collection: string;
  selected: string[];
  filters: Filters;
  total: number;
}>();
const emit = defineEmits<{ changed: []; gallery: [] }>();
const scope = ref<'selected' | 'filtered'>(props.selected.length ? 'selected' : 'filtered');
const find = ref('');
const replacement = ref('');
const locked = ref(false);
const batch = ref<CaptionBatch>();
const batchTerms = ref<Replacement>();
const pending = ref<'preview' | 'apply' | 'undo'>();
const error = ref('');
const undoKey = 'last-caption-batch:' + props.collection;
const undoId = ref(sessionStorage.getItem(undoKey));
const hasFilters = computed(
  () => !!(props.filters.q || props.filters.processing || props.filters.caption),
);
const scopeCount = computed(() =>
  scope.value === 'selected' ? props.selected.length : props.total,
);
const search = computed(() => ({
  scope: scope.value,
  ...(scope.value === 'selected'
    ? { ids: props.selected }
    : {
        filters: Object.fromEntries(
          Object.entries(props.filters).filter(([key, value]) => key !== 'sort' && value),
        ),
      }),
  find: find.value,
  replace: replacement.value,
  include_locked: locked.value,
}));
const sameText = computed(() => !!find.value && find.value === replacement.value);
const canSearch = computed(() => !!find.value.trim() && !sameText.value && scopeCount.value > 0);
let revision = 0;
watch(
  () => JSON.stringify(search.value),
  () => {
    revision++;
    batch.value = undefined;
    batchTerms.value = undefined;
    error.value = '';
  },
  { flush: 'sync' },
);

async function execute(command: 'preview' | 'apply' | 'undo') {
  if (pending.value || (command === 'preview' && !canSearch.value)) {
    return;
  }
  const id = command === 'undo' ? undoId.value : batch.value?.id;
  if (command !== 'preview' && !id) {
    return;
  }
  const request = search.value;
  const atStart = revision;
  const terms =
    command === 'preview'
      ? { find: request.find, replace: request.replace }
      : batch.value?.id === id
        ? batchTerms.value
        : undefined;
  error.value = '';
  pending.value = command;
  try {
    await openSession();
    const data =
      command === 'preview'
        ? await previewCaptions(props.collection, request)
        : await changeCaptions(id!, command);
    if (command === 'apply' && data.entries.some((entry) => entry.state === 'applied')) {
      undoId.value = data.id;
      sessionStorage.setItem(undoKey, data.id);
    } else if (command === 'undo') {
      undoId.value = null;
      sessionStorage.removeItem(undoKey);
    }
    if (atStart === revision) {
      batch.value = data;
      batchTerms.value = terms;
    }
    if (command !== 'preview') {
      emit('changed');
    }
  } catch (e) {
    if (atStart === revision) {
      error.value =
        e instanceof Error && !(e instanceof TypeError)
          ? e.message
          : 'Не удалось обработать подписи. Повторите попытку.';
    }
  } finally {
    pending.value = undefined;
  }
}
</script>
<template>
  <CollectionToolPanel
    title="Замена в подписях"
    description="Найдите слово или фразу в подписях исходников коллекции. Перед сохранением вы сможете сравнить оба текста для каждого кадра."
  >
    <template #actions>
      <button
        v-if="undoId"
        type="button"
        class="secondary"
        :disabled="!!pending"
        @click="execute('undo')"
      >
        <Undo2
          :size="16"
          aria-hidden="true"
        />{{ pending === 'undo' ? 'Отменяем…' : 'Отменить последнюю замену' }}
      </button>
    </template>
    <form @submit.prevent="execute('preview')">
      <fieldset
        :disabled="pending === 'apply' || pending === 'undo'"
        class="settings"
      >
        <legend class="scope-title">Где искать</legend>
        <div class="scope-row">
          <div class="scope-choices">
            <label class="choice">
              <input
                v-model="scope"
                type="radio"
                name="caption-scope"
                value="selected"
              />
              <ListChecks
                :size="17"
                aria-hidden="true"
              />Отмеченные в галерее <b>{{ selected.length }}</b>
            </label>
            <label class="choice">
              <input
                v-model="scope"
                type="radio"
                name="caption-scope"
                value="filtered"
              />
              <Images
                :size="17"
                aria-hidden="true"
              />{{ hasFilters ? 'По фильтрам галереи' : 'Вся коллекция' }} <b>{{ total }}</b>
            </label>
          </div>
          <button
            type="button"
            class="gallery-link"
            @click="emit('gallery')"
          >
            <GalleryHorizontalEnd
              :size="15"
              aria-hidden="true"
            />Открыть галерею
          </button>
        </div>
        <p
          v-if="!scopeCount"
          class="scope-note"
        >
          {{
            scope === 'selected'
              ? 'Отметьте нужные исходники в галерее или выберите другую область поиска.'
              : 'В галерее по этому выбору нет исходников.'
          }}
        </p>
        <div class="word-fields">
          <label
            >Найти<input
              v-model="find"
              placeholder="Слово или фраза"
              maxlength="4096"
              required
          /></label>
          <ArrowRight
            class="direction"
            :size="18"
            aria-hidden="true"
          />
          <label
            >Заменить на<input
              v-model="replacement"
              placeholder="Новый текст"
              maxlength="4096"
              aria-describedby="caption-remove-help"
          /></label>
          <small id="caption-remove-help"
            >Оставьте поле пустым, чтобы удалить найденный текст.</small
          >
        </div>
        <div class="form-actions">
          <label class="lock-option"
            ><input
              v-model="locked"
              type="checkbox"
            /><LockKeyhole
              :size="15"
              aria-hidden="true"
            />Включить заблокированные подписи</label
          >
          <button
            type="submit"
            :class="batch ? 'secondary' : 'primary'"
            :disabled="!!pending || !canSearch"
          >
            <Search
              :size="16"
              aria-hidden="true"
            />{{ pending === 'preview' ? 'Ищем совпадения…' : 'Показать замены' }}
          </button>
        </div>
      </fieldset>
      <p
        v-if="sameText"
        class="scope-note"
        role="status"
      >
        Оба поля совпадают. Введите другой текст для замены.
      </p>
    </form>
    <ContextHint title="Как работает поиск и замена?">
      Поиск учитывает регистр и находит фразу даже внутри слова. При применении заменяются все её
      вхождения в каждой подходящей подписи. По умолчанию заблокированные подписи пропускаются.
    </ContextHint>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <CaptionReplacementResults
      v-if="batch"
      :key="batch.id + batch.state"
      :batch="batch"
      :terms="batchTerms"
      :busy="!!pending"
      :applying="pending === 'apply'"
      @apply="execute('apply')"
    />
  </CollectionToolPanel>
</template>
<style scoped>
.settings {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}
.scope-title {
  padding: 0;
  margin-bottom: 8px;
  font-size: 0.9rem;
  font-weight: 650;
}
.scope-row,
.scope-choices,
.form-actions,
.choice,
.lock-option {
  display: flex;
  align-items: center;
  gap: 8px;
}
.scope-row,
.form-actions {
  justify-content: space-between;
  flex-wrap: wrap;
}
.scope-choices {
  flex-wrap: wrap;
}
.choice {
  position: relative;
  min-height: 36px;
  box-sizing: border-box;
  padding: 5px 10px;
  font-size: 0.85rem;
  border: 1px solid var(--line);
  border-radius: 9px;
  color: var(--muted);
  cursor: pointer;
}
.choice input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
}
.choice:has(:checked) {
  color: #58357b;
  border-color: #aa8fc4;
  background: #f3edf9;
}
.choice:focus-within {
  outline: 2px solid var(--violet);
  outline-offset: 2px;
}
.choice b {
  min-width: 1.5em;
  text-align: center;
  font-variant-numeric: tabular-nums;
  background: #f1eef3;
  border-radius: 5px;
}
.choice:has(:checked) b {
  background: #e6d9f1;
}
.gallery-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: #604184;
  font-size: 0.85rem;
}
.scope-note {
  color: var(--muted);
  font-size: 0.87rem;
  margin: 8px 0 0;
}
.word-fields {
  display: grid;
  align-items: end;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  gap: 4px 12px;
  padding: 15px;
  margin: 16px 0 12px;
  border: 1px solid var(--line);
  border-radius: 11px;
  background: #faf8fc;
}
.word-fields label {
  min-width: 0;
}
.word-fields input {
  width: 100%;
}
.direction {
  align-self: end;
  margin-bottom: 10px;
  color: #887095;
}
small {
  grid-column: 3;
  color: var(--muted);
  font-size: 0.78rem;
  line-height: 1.4;
}
.lock-option {
  font-size: 0.86rem;
  cursor: pointer;
}
.lock-option svg {
  color: var(--muted);
}
.settings input[type='checkbox'] {
  accent-color: var(--violet);
  margin: 0;
}
:deep(.context-hint) {
  margin: 9px 0 0;
  font-size: 0.84rem;
}
@media (max-width: 640px) {
  .word-fields {
    grid-template-columns: minmax(0, 1fr);
    gap: 8px;
  }
  .direction {
    display: none;
  }
  small {
    grid-column: auto;
  }
  .form-actions {
    align-items: flex-start;
    gap: 12px;
  }
}
</style>
