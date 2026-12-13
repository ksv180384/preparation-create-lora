<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import {
  ArrowLeft,
  CheckCheck,
  ChevronLeft,
  ChevronRight,
  RefreshCw,
  Trash2,
  X,
} from 'lucide-vue-next';
import { apiData } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';
import PageHeading from '../../../shared/ui/PageHeading.vue';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import SelectAllCheckbox from '../../../shared/ui/SelectAllCheckbox.vue';

type ComfyFile = {
  area: 'input' | 'output';
  name: string;
  run_id: string;
  width: number;
  height: number;
  modified: number;
  bytes: number;
  revision: string;
};
const base = 'maintenance/comfy-files';
const files = ref<ComfyFile[]>([]);
const selection = ref<string[]>([]);
const loading = ref(true);
const deleting = ref(false);
const problem = ref('');
const notice = ref('');
const preview = ref<ComfyFile>();
const viewer = ref<HTMLDialogElement>();
const confirmDialog = ref<HTMLDialogElement>();
const pending = ref<ComfyFile[]>([]);
const labels = { input: 'Вход ComfyUI', output: 'Результат ComfyUI' };
const dates = new Intl.DateTimeFormat('ru', { dateStyle: 'medium', timeStyle: 'short' });
const quantity = new Intl.NumberFormat('ru', { maximumFractionDigits: 2 });
const formatSize = (n: number) =>
  n >= 1048576 ? quantity.format(n / 1048576) + ' МиБ' : quantity.format(n / 1024) + ' КиБ';
const resource = (f: ComfyFile) =>
  base + '/' + f.area + '/' + encodeURIComponent(f.name) + '?revision=' + f.revision;
const selected = computed(() => files.value.filter((f) => selection.value.includes(resource(f))));
function selectAll(checked: boolean) {
  selection.value = checked ? files.value.map(resource) : [];
}
const bytes = (list: ComfyFile[]) => list.reduce((sum, f) => sum + f.bytes, 0);
const groups = computed(() => {
  const grouped = new Map<string, ComfyFile[]>();
  for (const f of [...files.value].sort(
    (a, b) => b.modified - a.modified || a.name.localeCompare(b.name),
  )) {
    const peers = grouped.get(f.run_id);
    if (peers) {
      peers.push(f);
    } else {
      grouped.set(f.run_id, [f]);
    }
  }
  return Array.from(grouped.values(), (group) =>
    group.sort((a, b) => a.area.localeCompare(b.area) || a.name.localeCompare(b.name)),
  );
});
const displayOrder = computed(() => groups.value.flat());
const position = computed(() => (preview.value ? displayOrder.value.indexOf(preview.value) : -1));
function movePreview(by: number) {
  const next = displayOrder.value[position.value + by];
  if (position.value >= 0 && next) {
    preview.value = next;
  }
}
async function refresh() {
  loading.value = true;
  problem.value = '';
  try {
    await openSession();
    files.value = await apiData<ComfyFile[]>(base);
    selection.value = selected.value.map(resource);
  } catch (e) {
    problem.value = e instanceof Error ? e.message : 'Не удалось прочитать список файлов.';
  } finally {
    loading.value = false;
  }
}
async function showFile(f: ComfyFile) {
  preview.value = f;
  await nextTick();
  viewer.value?.showModal();
}
function confirmSelection() {
  pending.value = [...selected.value];
  if (pending.value.length) {
    confirmDialog.value?.showModal();
  }
}
async function removeSelected() {
  if (deleting.value || !pending.value.length) {
    return;
  }
  deleting.value = true;
  confirmDialog.value?.close();
  let removed = 0;
  let failure = '';
  for (const file of pending.value) {
    try {
      await apiData(resource(file), 'DELETE');
      files.value = files.value.filter((f) => resource(f) !== resource(file));
      removed++;
    } catch (e) {
      failure ||= e instanceof Error ? e.message : 'Не удалось удалить файл.';
    }
  }
  await refresh();
  notice.value = 'Удалено файлов: ' + removed + ' из ' + pending.value.length + '.';
  if (failure) {
    problem.value ||= failure;
  }
  pending.value = [];
  deleting.value = false;
}
onMounted(refresh);
</script>
<template>
  <section>
    <RouterLink
      class="back"
      :to="{ name: 'status' }"
      ><ArrowLeft :size="16" />Состояние сервисов</RouterLink
    >
    <PageHeading
      title="Файлы ComfyUI без записи о запуске"
      description="Слева в паре — изображение, переданное на обработку, справа — результат. Нажмите на изображение, чтобы рассмотреть его. Эти файлы можно удалить вручную."
    >
      <button
        class="secondary"
        :disabled="loading || deleting"
        @click="refresh"
      >
        <RefreshCw :size="16" />Обновить
      </button>
    </PageHeading>
    <p
      v-if="problem"
      role="alert"
    >
      {{ problem }}
    </p>
    <p
      v-if="notice"
      role="status"
    >
      {{ notice }}
    </p>
    <div
      v-if="files.length"
      class="file-toolbar panel"
    >
      <div>
        <SelectAllCheckbox
          :total="files.length"
          :selected-count="selected.length"
          :disabled="loading || deleting"
          @change="selectAll"
        />
        <span>Файлов {{ files.length }} · {{ formatSize(bytes(files)) }}</span>
      </div>
      <div>
        <strong aria-live="polite"
          >Выбрано {{ selected.length
          }}<template v-if="selected.length"> · {{ formatSize(bytes(selected)) }}</template></strong
        >
        <button
          class="secondary remove"
          :disabled="!selected.length || loading || deleting"
          @click="confirmSelection"
        >
          <Trash2 :size="15" />{{ deleting ? 'Удаление…' : 'Удалить выбранные' }}
        </button>
      </div>
    </div>
    <p
      v-if="loading && !files.length"
      role="status"
    >
      Загрузка изображений…
    </p>
    <EmptyState
      v-else-if="!files.length && !problem"
      :icon="CheckCheck"
      title="Файлов для просмотра нет"
    />
    <div
      v-else
      class="groups"
    >
      <article
        v-for="group in groups"
        :key="group[0]!.run_id"
        class="pair panel"
      >
        <div
          v-for="file in group"
          :key="resource(file)"
          class="file"
        >
          <label
            ><input
              v-model="selection"
              type="checkbox"
              :value="resource(file)"
              :disabled="loading || deleting"
              :aria-label="'Выбрать: ' + labels[file.area] + ', ' + file.name"
            />{{ labels[file.area] }}</label
          >
          <button
            class="thumb"
            :disabled="loading || deleting"
            :aria-label="'Увеличить: ' + labels[file.area] + ', ' + file.name"
            @click="showFile(file)"
          >
            <img
              loading="lazy"
              :src="'/api/' + resource(file)"
              :alt="labels[file.area]"
            />
          </button>
          <small>{{ file.width }} × {{ file.height }} · {{ formatSize(file.bytes) }}</small>
          <small>{{ dates.format(file.modified * 1000) }}</small>
          <small
            class="filename"
            :title="file.name"
            >{{ file.name }}</small
          >
        </div>
      </article>
    </div>
    <dialog
      ref="viewer"
      class="file-dialog"
      aria-label="Просмотр изображения"
      @keydown.left.prevent="movePreview(-1)"
      @keydown.right.prevent="movePreview(1)"
      @close="preview = undefined"
    >
      <template v-if="preview"
        ><header>
          <strong aria-live="polite"
            >{{ labels[preview.area] }} · {{ position + 1 }} из {{ displayOrder.length }}</strong
          ><button
            class="secondary"
            aria-label="Закрыть просмотр"
            @click="viewer?.close()"
          >
            <X :size="18" />
          </button>
        </header>
        <img
          :key="resource(preview)"
          :src="'/api/' + resource(preview)"
          :alt="labels[preview.area]"
        /><small class="filename"
          >{{ preview.name }} · {{ preview.width }} × {{ preview.height }}</small
        >
        <footer class="viewer-controls">
          <label
            ><input
              v-model="selection"
              type="checkbox"
              :value="resource(preview)"
              autofocus
            />Выбрать для удаления</label
          >
          <div class="pager">
            <button
              type="button"
              class="secondary"
              :disabled="position <= 0"
              aria-label="Предыдущее изображение"
              title="Предыдущее изображение (←)"
              @click="movePreview(-1)"
            >
              <ChevronLeft :size="18" />
            </button>
            <button
              type="button"
              class="secondary"
              :disabled="position + 1 >= displayOrder.length"
              aria-label="Следующее изображение"
              title="Следующее изображение (→)"
              @click="movePreview(1)"
            >
              <ChevronRight :size="18" />
            </button>
          </div>
        </footer>
      </template>
    </dialog>
    <dialog
      ref="confirmDialog"
      class="confirm-dialog"
      aria-labelledby="confirm-title"
    >
      <h2 id="confirm-title">Удалить выбранные файлы?</h2>
      <p>
        Файлов для удаления: {{ pending.length }} · {{ formatSize(bytes(pending)) }}. Восстановить
        их из студии будет невозможно.
      </p>
      <footer>
        <button
          class="secondary"
          autofocus
          @click="confirmDialog?.close()"
        >
          Отмена</button
        ><button
          class="primary"
          @click="removeSelected"
        >
          <Trash2 :size="16" />Удалить
        </button>
      </footer>
    </dialog>
  </section>
</template>
<style scoped>
.back,
.file-toolbar,
.file-toolbar div,
.file label,
header,
footer {
  display: flex;
  align-items: center;
  gap: 8px;
}
.back {
  width: fit-content;
  margin-bottom: 12px;
}
.file-toolbar {
  position: sticky;
  top: 6px;
  z-index: 2;
  justify-content: space-between;
  margin-bottom: 14px;
  padding: 10px 14px;
  box-shadow: 0 3px 12px #3420470c;
}
.file-toolbar,
.file-toolbar div {
  flex-wrap: wrap;
}
.file-toolbar span,
.file small,
.file-dialog small {
  color: var(--muted);
}
.remove:not(:disabled) {
  color: #953d52;
}
.groups {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 360px), 1fr));
  gap: 12px;
}
.pair {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-content: start;
  gap: 12px;
  padding: 14px;
}
.file {
  min-width: 0;
  display: grid;
  align-content: start;
  gap: 4px;
}
.file label {
  cursor: pointer;
  font-weight: 650;
  font-size: 0.86rem;
}
.file label input {
  width: 16px;
  height: 16px;
  accent-color: var(--accent, #7049a0);
}
.thumb {
  display: grid;
  width: 100%;
  padding: 0;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: #f2eff4;
  cursor: zoom-in;
  margin: 4px 0;
}
.thumb img {
  width: 100%;
  height: 145px;
  object-fit: contain;
}
.filename {
  display: block;
  overflow-wrap: anywhere;
  font-size: 0.72rem;
}
dialog {
  box-sizing: border-box;
  position: fixed;
  inset: 0;
  margin: auto;
  padding: 18px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: white;
  color: inherit;
  max-width: calc(100vw - 28px);
  max-height: 92dvh;
}
dialog::backdrop {
  background: #211c2ac4;
}
.file-dialog {
  width: min(94vw, 1000px);
}
.file-dialog img {
  display: block;
  width: 100%;
  height: clamp(72px, min(62dvh, 92dvh - 180px), 690px);
  border-radius: 8px;
  background: #f3f1f5;
  object-fit: contain;
  margin: 12px auto;
}
header {
  justify-content: space-between;
}
.confirm-dialog {
  width: 410px;
}
footer {
  justify-content: flex-end;
}
.viewer-controls {
  justify-content: space-between;
  flex-wrap: wrap;
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--line);
}
.viewer-controls label,
.pager {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}
.viewer-controls label {
  cursor: pointer;
  font-weight: 600;
}
.viewer-controls input {
  accent-color: var(--violet);
  width: 16px;
  height: 16px;
}
@media (max-width: 480px) {
  .pair {
    gap: 8px;
    padding: 10px;
  }
  .thumb img {
    height: 110px;
  }
  .file-toolbar {
    position: static;
  }
}
</style>
