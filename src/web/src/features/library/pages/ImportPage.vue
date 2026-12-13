<script setup lang="ts">
import PageHeading from '../../../shared/ui/PageHeading.vue';
import ContextHint from '../../../shared/ui/ContextHint.vue';
import { computed, onMounted, onUnmounted, ref, useTemplateRef } from 'vue';
import { Upload } from 'lucide-vue-next';
import { openSession } from '../../../shared/api/session';
import {
  begin,
  inspect,
  transferEntry,
  sendLimited,
  type Entry,
  type Manifest,
} from '../api/importFiles';

const props = defineProps<{ collection: string }>();
const storageKey = 'studio-import:' + props.collection;
function blank(): Manifest {
  return { key: globalThis.crypto.randomUUID(), entries: [] };
}
function restore(): Manifest {
  try {
    return JSON.parse(sessionStorage.getItem(storageKey) ?? 'null') ?? blank();
  } catch {
    return blank();
  }
}
const manifest = ref<Manifest>(restore()),
  attached = ref(new Map<string, File>()),
  sent = ref<Record<string, number>>({});
const input = useTemplateRef('input'),
  folder = useTemplateRef('folder');
const busy = ref(false),
  error = ref(''),
  drag = ref(false);
let timer: ReturnType<typeof setTimeout>,
  alive = true;
const statuses: Record<string, string> = {
  pending: 'Ожидает передачи',
  checking: 'Проверка на сервере',
  waiting_pair: 'Ожидает изображение',
  unmatched: 'Без пары',
  conflict: 'Конфликт подписи',
  ready: 'Готово',
  failed: 'Ошибка проверки',
  transfer_error: 'Ошибка передачи',
};
const remaining = computed(() =>
  manifest.value.entries.filter(
    (e) =>
      ['pending', 'failed', 'transfer_error'].includes(e.status) &&
      attached.value.has(e.upload_key),
  ),
);
function persist() {
  sessionStorage.setItem(storageKey, JSON.stringify(manifest.value));
}
function choose(files: FileList | null) {
  if (!files || busy.value) {
    return;
  }
  for (const file of Array.from(files)) {
    const path = file.webkitRelativePath || file.name;
    let entry = manifest.value.entries.find(
      (e) => e.relative_path === path && e.bytes === file.size,
    );
    if (!entry) {
      if (manifest.value.id) {
        error.value = 'Для других файлов начните новый пакет.';
        continue;
      }
      entry = {
        upload_key: globalThis.crypto.randomUUID(),
        relative_path: path,
        bytes: file.size,
        status: 'pending',
      };
      manifest.value.entries.push(entry);
    }
    attached.value.set(entry.upload_key, file);
  }
  persist();
}
async function refresh() {
  if (!manifest.value.id || !alive) {
    return;
  }
  clearTimeout(timer);
  try {
    const rows = await inspect(manifest.value.id);
    if (!alive) {
      return;
    }
    for (const row of rows) {
      const local = manifest.value.entries.find((e) => e.upload_key === row.upload_key);
      if (local && !(row.status === 'pending' && local.status === 'transfer_error')) {
        Object.assign(local, row);
      }
    }
    persist();
  } catch (e) {
    if (alive) {
      error.value = e instanceof Error ? e.message : 'Ошибка обновления.';
    }
  }
  if (
    alive &&
    manifest.value.entries.some((e) => ['checking', 'waiting_pair'].includes(e.status))
  ) {
    timer = setTimeout(refresh, 1200);
  }
}
async function run() {
  if (busy.value) {
    return;
  }
  busy.value = true;
  error.value = '';
  clearTimeout(timer);
  try {
    await openSession();
    if (!manifest.value.id) {
      manifest.value.id = await begin(props.collection, manifest.value);
      persist();
    } else {
      await refresh();
    }
    const batch = manifest.value.id;
    await sendLimited(remaining.value, async (entry: Entry) => {
      await transferEntry(batch, entry, attached.value.get(entry.upload_key)!, (n) => {
        sent.value[entry.upload_key] = n;
      });
      persist();
    });
    await refresh();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Ошибка импорта.';
  } finally {
    busy.value = false;
  }
}
function reset() {
  clearTimeout(timer);
  manifest.value = blank();
  attached.value.clear();
  sent.value = {};
  error.value = '';
  persist();
}
function select(event: Event) {
  const target = event.target as HTMLInputElement;
  choose(target.files);
  target.value = '';
}
onMounted(async () => {
  try {
    await openSession();
    await refresh();
  } catch {
    error.value = 'Не удалось открыть сессию.';
  }
});
onUnmounted(() => {
  alive = false;
  clearTimeout(timer);
});
</script>
<template>
  <section>
    <PageHeading
      title="Импорт исходников"
      description="Добавьте изображения и подписи в коллекцию. Перед отправкой можно проверить список файлов."
    />
    <div class="panel panel-body">
      <div
        class="dropzone"
        :class="{ drag }"
        @dragover.prevent="drag = true"
        @dragleave.prevent="drag = false"
        @drop.prevent="
          drag = false;
          choose($event.dataTransfer?.files ?? null);
        "
      >
        <span class="metric-icon violet"><Upload :size="23" /></span>
        <h2>Перетащите сюда файлы</h2>
        <p>JPEG, PNG, WebP · до 50 МиБ. Подпись — TXT в UTF-8 до 64 КиБ.</p>
        <div class="actions">
          <button
            class="primary"
            :disabled="busy"
            @click="input?.click()"
          >
            Выбрать файлы</button
          ><button
            class="secondary"
            :disabled="busy"
            @click="folder?.click()"
          >
            Выбрать папку
          </button>
        </div>
      </div>
      <input
        ref="input"
        type="file"
        multiple
        accept=".jpeg,.jpg,.png,.webp,.txt"
        hidden
        @change="select"
      /><input
        ref="folder"
        type="file"
        multiple
        webkitdirectory
        hidden
        @change="select"
      />
      <ContextHint title="Как связать изображение с подписью?"
        >Положите текстовый файл рядом с изображением и дайте им общее имя, например portrait.jpg и
        portrait.txt. Если в разных подпапках есть одинаковые имена, используйте «Выбрать папку»,
        чтобы сохранить пути.</ContextHint
      >
      <ul class="import-list">
        <li
          v-for="e in manifest.entries"
          :key="e.upload_key"
          class="spread"
        >
          <span>{{ e.relative_path }}</span
          ><span
            >{{ statuses[e.status] ?? e.status }} ·
            {{
              sent[e.upload_key] ?? (e.status === 'ready' || e.status === 'checking' ? e.bytes : 0)
            }}
            / {{ e.bytes }} Б</span
          ><span v-if="e.message">{{ e.message }}</span
          ><span
            v-if="
              ['pending', 'transfer_error', 'failed'].includes(e.status) &&
              !attached.has(e.upload_key)
            "
            >Выберите файл повторно</span
          >
        </li>
      </ul>
      <p
        v-if="error"
        role="alert"
      >
        {{ error }}
      </p>
      <div class="modal-foot">
        <button
          class="secondary"
          v-if="manifest.entries.length"
          :disabled="busy || manifest.entries.some((e) => e.status === 'checking')"
          @click="reset"
        >
          Новый пакет
        </button>
        <button
          class="primary"
          :disabled="!remaining.length || busy"
          @click="run"
        >
          {{ manifest.id ? 'Повторить незавершённые' : 'Импортировать' }}
        </button>
      </div>
    </div>
  </section>
</template>
