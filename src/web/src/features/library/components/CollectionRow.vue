<script setup lang="ts">
import { computed, nextTick, ref, useId, useTemplateRef } from 'vue';
import {
  Archive,
  ArrowUpRight,
  Folder,
  Images,
  MoreHorizontal,
  Pencil,
  RotateCcw,
  Trash2,
  Upload,
} from 'lucide-vue-next';
import { RouterLink } from 'vue-router';
import { changeCollection, type LibraryCard } from '../api/collections';
import { savedQuery } from '../api/galleryLocation';
import { notify } from '../../../shared/ui/toasts';

const props = defineProps<{ item: LibraryCard }>();
const emit = defineEmits<{ changed: [] }>();
const expanded = ref(false);
const editing = ref(false);
const draft = ref('');
const busy = ref(false);
const error = ref('');
const failedCover = ref<string | null>(null);
const toolsId = useId();
const optionsButton = useTemplateRef('optionsButton');
const nameInput = useTemplateRef('nameInput');
const frames = computed(() => {
  const count = props.item.assets_count;
  const form = new Intl.PluralRules('ru').select(count);
  const noun = form === 'one' ? 'кадр' : form === 'few' ? 'кадра' : 'кадров';
  return count.toLocaleString('ru') + ' ' + noun;
});
const gallery = computed(() => ({
  name: 'gallery',
  params: { collection: props.item.id },
  query: savedQuery(props.item.id),
}));
function closeTools() {
  expanded.value = false;
  editing.value = false;
  optionsButton.value?.focus();
}
function toggleTools() {
  if (expanded.value) {
    closeTools();
  } else {
    expanded.value = true;
  }
}
async function edit() {
  draft.value = props.item.name;
  editing.value = true;
  error.value = '';
  await nextTick();
  nameInput.value?.focus();
  nameInput.value?.select();
}
async function submit(action: Parameters<typeof changeCollection>[1]) {
  if (busy.value) {
    return;
  }
  busy.value = true;
  error.value = '';
  try {
    const { data } = await changeCollection(props.item, action, draft.value.trim());
    const messages = {
      rename: 'Новое название сохранено.',
      archive: 'Коллекция перенесена в архив.',
      unarchive: 'Коллекция возвращена из архива.',
      trash: 'Коллекция перемещена в корзину.',
      restore: data.archived_at ? 'Коллекция восстановлена в архиве.' : 'Коллекция восстановлена.',
    };
    notify(messages[action], 'success');
    expanded.value = false;
    editing.value = false;
    emit('changed');
  } catch (reason) {
    error.value = reason instanceof Error ? reason.message : 'Не удалось сохранить изменение.';
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <li
    class="collection-card"
    :class="{ archived: item.archived_at, trashed: item.deleted_at }"
  >
    <component
      :is="item.deleted_at ? 'div' : RouterLink"
      v-bind="item.deleted_at ? {} : { to: gallery }"
      class="card-main"
    >
      <div class="card-cover">
        <img
          v-if="
            item.cover_thumbnail_id && item.cover_thumbnail_id !== failedCover && !item.deleted_at
          "
          :src="'/api/media/' + item.cover_thumbnail_id"
          alt=""
          loading="lazy"
          decoding="async"
          @error="failedCover = item.cover_thumbnail_id"
        />
        <span
          v-else
          class="folder-cover"
          aria-hidden="true"
        >
          <component
            :is="item.deleted_at ? Trash2 : item.archived_at ? Archive : Folder"
            :size="42"
            :stroke-width="1.25"
          />
        </span>
      </div>
      <div class="card-heading">
        <h2>{{ item.name }}</h2>
        <ArrowUpRight
          v-if="!item.deleted_at"
          :size="19"
          aria-hidden="true"
        />
      </div>
      <p
        v-if="item.description"
        class="description"
      >
        {{ item.description }}
      </p>
    </component>
    <div class="card-footer">
      <span class="frame-count"
        ><Images
          :size="15"
          aria-hidden="true"
        />{{ frames }}</span
      >
      <template v-if="!item.deleted_at">
        <RouterLink
          class="card-action"
          :to="{ name: 'import', params: { collection: item.id } }"
          :aria-label="'Импорт в коллекцию «' + item.name + '»'"
        >
          <Upload
            :size="15"
            aria-hidden="true"
          />Импорт
        </RouterLink>
        <button
          ref="optionsButton"
          class="card-action more"
          type="button"
          :aria-expanded="expanded"
          :aria-controls="toolsId"
          :aria-label="'Действия с коллекцией «' + item.name + '»'"
          title="Действия с коллекцией"
          :disabled="busy"
          @click="toggleTools"
        >
          <MoreHorizontal
            :size="19"
            aria-hidden="true"
          />
        </button>
      </template>
      <button
        v-else
        type="button"
        class="card-action"
        :disabled="busy"
        @click="submit('restore')"
      >
        <RotateCcw
          :size="15"
          aria-hidden="true"
        />Восстановить
      </button>
    </div>
    <div
      v-if="!item.deleted_at"
      v-show="expanded"
      :id="toolsId"
      class="card-tools"
      @keydown.esc.stop="closeTools"
    >
      <form
        v-if="editing"
        @submit.prevent="submit('rename')"
      >
        <label
          >Новое название<input
            ref="nameInput"
            v-model="draft"
            required
            maxlength="255"
            :disabled="busy"
        /></label>
        <button
          type="submit"
          class="primary"
          :disabled="busy || !draft.trim()"
        >
          Сохранить
        </button>
        <button
          type="button"
          class="secondary"
          :disabled="busy"
          @click="closeTools"
        >
          Отмена
        </button>
      </form>
      <template v-else>
        <button
          type="button"
          :disabled="busy"
          @click="edit"
        >
          <Pencil
            :size="15"
            aria-hidden="true"
          />Переименовать
        </button>
        <button
          type="button"
          :disabled="busy"
          @click="submit(item.archived_at ? 'unarchive' : 'archive')"
        >
          <Archive
            :size="15"
            aria-hidden="true"
          />{{ item.archived_at ? 'Вернуть из архива' : 'В архив' }}
        </button>
        <button
          type="button"
          class="trash-action"
          :disabled="busy"
          @click="submit('trash')"
        >
          <Trash2
            :size="15"
            aria-hidden="true"
          />В корзину
        </button>
      </template>
    </div>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
  </li>
</template>
<style scoped>
.collection-card {
  min-width: 0;
  overflow: hidden;
  border: 1px solid #dfdae5;
  border-radius: 15px;
  background: #fff;
  box-shadow: 0 2px 6px #2b1d3d08;
}
.collection-card:focus-within {
  border-color: #9c87b6;
}
.card-main {
  display: block;
  color: var(--ink);
}
a.card-main:hover h2 {
  color: #684493;
}
a.card-main:focus-visible {
  outline: 3px solid #795baa;
  outline-offset: -3px;
  border-radius: 13px 13px 0 0;
}
.card-cover {
  display: grid;
  place-items: center;
  height: clamp(150px, 15vw, 215px);
  background-color: #eee8f5;
  background-image: radial-gradient(#cebfdf 1px, transparent 1px);
  background-size: 12px 12px;
}
.archived .card-cover {
  background-color: #f3ece0;
  background-image: radial-gradient(#d7cdbb 1px, transparent 1px);
}
.trashed .card-cover {
  background-color: #eeedf0;
  background-image: radial-gradient(#d4cfd6 1px, transparent 1px);
}
.card-cover img {
  width: 100%;
  height: 100%;
  min-height: 0;
  object-fit: contain;
  background: linear-gradient(115deg, #39353f, #25232a);
}
.folder-cover {
  display: grid;
  place-items: center;
  padding: 16px;
  border-radius: 19px;
  background: #ffffffab;
  color: #927ca6;
}
.archived .folder-cover {
  color: #937b55;
}
.trashed .folder-cover {
  color: #86808a;
}
.card-heading {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  padding: 16px 18px 12px;
}
.card-heading h2 {
  min-width: 0;
  color: inherit;
  font-size: 1.14rem;
  line-height: 1.3;
  letter-spacing: -0.02em;
  overflow-wrap: anywhere;
}
.card-heading svg {
  flex: none;
  align-self: center;
  color: #8a779e;
}
.description {
  margin: -4px 18px 13px;
  font-size: 0.88rem;
  line-height: 1.5;
  color: var(--muted);
  overflow-wrap: anywhere;
}
.card-footer {
  display: flex;
  align-items: center;
  gap: 6px;
  border-top: 1px solid #eeeaf1;
  padding: 6px 12px 6px 18px;
}
.frame-count,
.card-action,
.card-tools > button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.84rem;
}
.frame-count {
  margin-right: auto;
  color: var(--muted);
}
.card-action,
.card-tools > button {
  min-height: 35px;
  padding: 5px 8px;
  border-radius: 7px;
  color: #68468d;
  font-weight: 600;
}
.card-action:hover,
.card-action[aria-expanded='true'],
.card-tools > button:hover {
  background: #f0ebf6;
}
.more {
  min-width: 35px;
  justify-content: center;
}
.card-tools,
.card-tools form {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}
.card-tools {
  padding: 9px 12px;
  background: #fbf9fc;
  border-top: 1px solid var(--line);
}
.card-tools form {
  width: 100%;
}
.card-tools label,
.card-tools input {
  width: 100%;
}
.card-tools .trash-action {
  color: #994252;
}
@media (max-width: 520px) {
  .card-main {
    display: grid;
    grid-template-columns: 78px minmax(0, 1fr);
    align-items: center;
    padding: 10px;
    column-gap: 12px;
  }
  .card-cover {
    grid-row: 1 / span 2;
    height: 78px;
    overflow: hidden;
    border-radius: 9px;
  }
  .folder-cover {
    padding: 7px;
    border-radius: 10px;
  }
  .folder-cover svg {
    width: 28px;
    height: 28px;
  }
  .card-heading {
    grid-row: 1 / span 2;
    padding: 0;
  }
  .card-main:has(.description) .card-heading {
    grid-row: 1;
  }
  .description {
    grid-column: 2;
    margin: 4px 0 0;
  }
  .card-footer {
    padding: 3px 8px 3px 12px;
  }
  .card-action,
  .card-tools > button {
    min-height: 42px;
  }
  .more {
    min-width: 42px;
  }
}
</style>
