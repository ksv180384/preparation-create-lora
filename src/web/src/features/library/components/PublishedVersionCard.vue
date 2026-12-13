<script setup lang="ts">
import { nextTick, ref, useTemplateRef } from 'vue';
import { CopyPlus, FolderOutput, Package, Trash2 } from 'lucide-vue-next';
import { useRouter } from 'vue-router';
import { apiData, createOnce } from '../../../shared/api/apiData';
import { notify } from '../../../shared/ui/toasts';
import { prepareExport, type PublishedVersion } from '../api/publication';
import RevisionZipButton from './RevisionZipButton.vue';

const props = defineProps<{
  revision: PublishedVersion;
  collection: string;
  dirty: boolean;
  download: boolean;
}>();
const emit = defineEmits<{ removed: [id: string]; fork: [id: string]; started: [] }>();
const router = useRouter();
const confirm = ref(false);
const trash = useTemplateRef('trash');
const keep = useTemplateRef('keep');
const pending = ref<'fork' | 'folder' | 'remove'>();
const error = ref('');
const date = new Intl.DateTimeFormat('ru', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
});
async function askRemove(value: boolean) {
  if (pending.value) {
    return;
  }
  confirm.value = value;
  error.value = '';
  await nextTick();
  (value ? keep.value : trash.value)?.focus({ preventScroll: true });
}
async function execute(command: 'fork' | 'folder' | 'remove') {
  if (pending.value) {
    return;
  }
  pending.value = command;
  error.value = '';
  try {
    const id = props.revision.id;
    if (command === 'remove') {
      await apiData('revisions/' + id, 'DELETE');
      emit('removed', id);
      notify('Версия ' + props.revision.number + ' удалена.', 'success');
    } else if (command === 'fork') {
      const draft = await createOnce<{ id: string }>('revisions/' + id + '/fork', {});
      emit('fork', draft.id);
    } else {
      await prepareExport(id, 'folder');
      await router.push({ name: 'exports', params: { collection: props.collection } });
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось выполнить действие.';
  } finally {
    pending.value = undefined;
  }
}
</script>
<template>
  <article
    :id="'revision-' + revision.id"
    class="version-card"
    :aria-label="(revision.name || 'Набор') + ' · версия ' + revision.number"
    tabindex="-1"
  >
    <div class="top">
      <span class="symbol"
        ><Package
          :size="19"
          aria-hidden="true"
      /></span>
      <div class="identity">
        <h4>
          {{ revision.name || 'Набор' }} <small>Версия {{ revision.number }}</small>
        </h4>
        <p>
          Кадров · {{ revision.item_count }} <span aria-hidden="true">/</span>
          <time :datetime="revision.published_at">{{
            date.format(new Date(revision.published_at))
          }}</time>
        </p>
      </div>
      <div class="actions">
        <RevisionZipButton
          :prepare="() => prepareExport(revision.id, 'zip')"
          :start="download"
          @started="emit('started')"
        />
        <button
          ref="trash"
          type="button"
          class="trash secondary"
          :disabled="!!pending"
          :aria-label="'Удалить версию ' + revision.number"
          :aria-expanded="confirm"
          title="Удалить опубликованную версию"
          @click="askRemove(!confirm)"
        >
          <Trash2
            :size="16"
            aria-hidden="true"
          />
        </button>
      </div>
    </div>
    <div
      v-if="confirm"
      class="confirm"
      role="group"
      :aria-label="'Подтверждение удаления версии ' + revision.number"
      @keydown.esc.stop.prevent="askRemove(false)"
    >
      <div>
        <strong>Удалить версию {{ revision.number }}?</strong>
        <p>Черновик, исходники и уже собранные экспорты сохранятся.</p>
      </div>
      <button
        ref="keep"
        class="secondary"
        type="button"
        :disabled="!!pending"
        @click="askRemove(false)"
      >
        Оставить
      </button>
      <button
        class="remove"
        type="button"
        :disabled="!!pending"
        @click="execute('remove')"
      >
        {{ pending === 'remove' ? 'Удаляем…' : 'Удалить версию' }}
      </button>
    </div>
    <div
      v-else
      class="secondary-actions"
    >
      <button
        type="button"
        :disabled="!!pending || dirty"
        @click="execute('fork')"
      >
        <CopyPlus :size="15" />Создать черновик из версии
      </button>
      <button
        type="button"
        :disabled="!!pending"
        @click="execute('folder')"
      >
        <FolderOutput :size="15" />Экспортировать папку
      </button>
      <details v-if="revision.has_base && revision.diff">
        <summary>Изменения с прошлой версии</summary>
        <p>
          Добавлено {{ revision.diff.added.length }} · Убрано {{ revision.diff.removed.length }} ·
          Обновлено {{ revision.diff.changed.length }}
        </p>
      </details>
    </div>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
  </article>
</template>
<style scoped>
.version-card {
  min-width: 0;
  border: 1px solid var(--line);
  border-radius: 11px;
  background: white;
  scroll-margin-block: 4rem;
}
.top,
.actions,
.secondary-actions,
.confirm {
  display: flex;
  align-items: center;
  gap: 8px 12px;
  flex-wrap: wrap;
}
.top {
  padding: 13px 15px;
}
.symbol {
  flex: none;
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 9px;
  color: #735689;
  background: #f4eff7;
}
.identity {
  min-width: 0;
  flex: 1 1 11rem;
}
h4 {
  display: flex;
  align-items: baseline;
  gap: 5px 9px;
  flex-wrap: wrap;
  margin: 0;
  font-size: 0.95rem;
  overflow-wrap: anywhere;
}
small {
  font-size: 0.77rem;
  color: #66447f;
  background: #f1eaf6;
  border-radius: 5px;
  padding: 2px 6px;
  white-space: nowrap;
  font-weight: 600;
}
p {
  margin: 3px 0 0;
  color: var(--muted);
  font-size: 0.83rem;
  line-height: 1.45;
}
.identity p span {
  margin: 0 4px;
  color: #b5acbc;
}
.actions {
  align-items: flex-start;
}
.trash {
  display: grid;
  place-items: center;
  width: 36px;
  padding: 0;
  color: #86616a;
}
.trash:hover {
  color: #992e48;
}
.secondary-actions,
.confirm {
  padding: 6px 15px;
  border-top: 1px solid var(--line);
  background: #faf8fb;
  border-radius: 0 0 11px 11px;
}
.secondary-actions button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 2px;
  min-height: 30px;
  font-size: 0.82rem;
  color: #644577;
}
.secondary-actions details {
  font-size: 0.81rem;
  color: var(--muted);
  margin-left: auto;
}
.confirm {
  padding: 10px 15px;
  background: #fff7f7;
}
.confirm div {
  flex: 1 1 230px;
}
.confirm strong {
  font-size: 0.9rem;
}
.remove {
  color: white;
  background: #9b354b;
  border-radius: 8px;
  padding: 7px 12px;
}
@media (max-width: 600px) {
  .top {
    align-items: flex-start;
  }
  .actions {
    width: 100%;
  }
  .secondary-actions details {
    margin-left: 0;
  }
}
</style>
