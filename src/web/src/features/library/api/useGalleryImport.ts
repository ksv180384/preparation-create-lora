import { computed, onBeforeUnmount, ref, shallowReactive } from 'vue';
import { openSession } from '../../../shared/api/session';
import {
  begin,
  inspect,
  transferEntry,
  sendLimited,
  type Entry,
  type Manifest,
} from './importFiles';

type Batch = { manifest: Manifest; files: Map<string, File> };
export function useGalleryImport(collection: string, added: () => void) {
  const pending: Batch[] = [];
  const busy = ref(false);
  const completed = ref(0),
    total = ref(0),
    checking = ref(false);
  const previews = shallowReactive(new Map<string, File>());
  const rejected = ref<string[]>([]);
  const errors = ref<string[]>([]);
  const retryable = ref(false);
  const retry: Batch[] = [];
  let mounted = true;
  const status = computed(() => {
    if (!total.value) {
      return '';
    }
    if (busy.value) {
      return (
        (checking.value ? 'Проверяем файлы' : 'Загружаем файлы') +
        ' · добавлено ' +
        completed.value +
        ' из ' +
        total.value
      );
    }
    return 'Файлов в коллекции: ' + completed.value + ' из ' + total.value + '.';
  });
  async function process(batch: Batch) {
    await openSession();
    const manifest = batch.manifest;
    manifest.id ??= await begin(collection, manifest);
    const id = manifest.id;
    const entries = manifest.entries.filter((e) => batch.files.has(e.upload_key));
    await sendLimited(
      entries.filter((e) => ['pending', 'transfer_error', 'failed'].includes(e.status)),
      (e) => transferEntry(id, e, batch.files.get(e.upload_key)!),
    );
    checking.value = true;
    while (mounted) {
      const byKey = new Map((await inspect(id)).map((e) => [e.upload_key, e]));
      let changed = false;
      for (const entry of entries) {
        if (!batch.files.has(entry.upload_key)) {
          continue;
        }
        const row = byKey.get(entry.upload_key);
        if (row && !(row.status === 'pending' && entry.status === 'transfer_error')) {
          Object.assign(entry, row);
        }
        if (entry.status === 'ready') {
          if (mounted && row?.asset_id) {
            previews.set(row.asset_id, batch.files.get(entry.upload_key)!);
          }
          completed.value++;
          batch.files.delete(entry.upload_key);
          changed = true;
        }
      }
      if (changed && mounted) {
        added();
      }
      if (!entries.some((e) => e.status === 'checking')) {
        break;
      }
      await new Promise((resolve) => setTimeout(resolve, 1000));
    }
    for (const entry of entries.filter((e) => batch.files.has(e.upload_key))) {
      errors.value.push(entry.relative_path + ' — ' + (entry.message || 'Файл не добавлен.'));
    }
  }
  async function drain() {
    if (busy.value) {
      return;
    }
    busy.value = true;
    try {
      while (pending.length) {
        const batch = pending.shift()!;
        checking.value = false;
        try {
          await process(batch);
        } catch (e) {
          errors.value.push(e instanceof Error ? e.message : 'Не удалось проверить импорт.');
        }
        if (batch.files.size) {
          retry.push(batch);
        }
      }
    } finally {
      busy.value = false;
      retryable.value = retry.length > 0;
    }
  }
  function add(files: FileList | null) {
    if (!files?.length) {
      return;
    }
    if (!busy.value && !retry.length) {
      rejected.value = [];
      completed.value = 0;
      total.value = 0;
      errors.value = [];
    }
    const valid = Array.from(files).filter((file) => {
      let reason = '';
      if (!/\.(jpe?g|png|webp)$/i.test(file.name)) {
        reason = 'Поддерживаются JPEG, PNG и WebP.';
      } else if (!file.size || file.size > 50 * 1024 * 1024) {
        reason = 'Нужен непустой файл размером до 50 МиБ.';
      }
      if (reason) {
        rejected.value.push(file.name + ' — ' + reason);
      }
      return !reason;
    });
    total.value += files.length;
    for (let i = 0; i < valid.length; i += 2000) {
      const attached = new Map<string, File>();
      const entries: Entry[] = valid.slice(i, i + 2000).map((file) => {
        const key = crypto.randomUUID();
        attached.set(key, file);
        return { upload_key: key, relative_path: file.name, bytes: file.size, status: 'pending' };
      });
      pending.push({ manifest: { key: crypto.randomUUID(), entries }, files: attached });
    }
    if (pending.length) {
      void drain();
    }
  }
  function repeat() {
    if (busy.value || !retry.length) {
      return;
    }
    pending.push(...retry.splice(0));
    errors.value = [];
    retryable.value = false;
    void drain();
  }
  onBeforeUnmount(() => {
    mounted = false;
  });
  return {
    add,
    repeat,
    busy,
    status,
    errors: computed(() => [...rejected.value, ...errors.value]),
    retryable,
    previews,
  };
}
