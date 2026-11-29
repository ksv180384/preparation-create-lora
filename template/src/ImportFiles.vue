<script setup>
import { ref } from "vue";
import { db, uid, now, save, toast, storeFile, closeDialog } from "./store";
const props = defineProps({ c: Object });
const files = ref([]),
  results = ref([]),
  busy = ref(false),
  finished = ref(false),
  drag = ref(false),
  done = ref(0);
const input = ref(),
  folder = ref();
function choose(list) {
  if (busy.value) return;
  const map = new Map(
    (finished.value ? [] : files.value).map((f) => [f.webkitRelativePath || f.name, f]),
  );
  for (const f of list) map.set(f.webkitRelativePath || f.name, f);
  files.value = [...map.values()];
  results.value = [];
  finished.value = false;
  done.value = 0;
}
const path = (f) => f.webkitRelativePath || f.name,
  base = (f) => path(f).replace(/\.[^.]+$/, "");
async function run() {
  busy.value = true;
  results.value = [];
  done.value = 0;
  const captions = new Map(
    files.value.filter((f) => /\.txt$/i.test(f.name)).map((f) => [base(f), f]),
  );
  const paired = new Set(),
    added = [];
  const job = {
    id: uid(),
    collection: props.c.id,
    title: "Импорт изображений",
    stage: "Проверка файлов в браузере",
    status: "running",
    done: 0,
    total: files.value.length,
  };
  db.jobs.unshift(job);
  const stored = db.jobs.find((j) => j.id === job.id);
  for (const f of files.value) {
    if (/\.txt$/i.test(f.name)) continue;
    let bitmap;
    try {
      if (
        !/\.(jpe?g|png|webp)$/i.test(f.name) ||
        !["image/jpeg", "image/png", "image/webp"].includes(f.type)
      )
        throw Error("Формат не поддерживается");
      if (f.size > db.settings.limit * 1048576)
        throw Error("Превышен лимит размера");
      bitmap = await createImageBitmap(f);
      if (bitmap.width * bitmap.height > db.settings.mp * 1e6)
        throw Error("Превышен лимит разрешения");
      const txt = captions.get(base(f)),
        caption = txt
          ? new TextDecoder("utf-8", { fatal: true }).decode(
              await txt.arrayBuffer(),
            )
          : "";
      const id = uid();
      await storeFile(id, f);
      added.push({
        id,
        collection: props.c.id,
        name: f.name,
        path: path(f),
        url: "local:" + id,
        width: bitmap.width,
        height: bitmap.height,
        bytes: f.size,
        status: "review",
        reason: "Проверить пригодность",
        caption,
        locked: !!txt,
        captionReviewed: !!caption,
        strokes: [],
        geometry: "Исходные пропорции",
      });
      if (txt) paired.add(base(f));
      results.value.push({ name: path(f), message: "Принято", ok: true });
    } catch (e) {
      results.value.push({
        name: path(f),
        message: e.message || "Не удалось прочитать файл",
        ok: false,
      });
    } finally {
      bitmap?.close();
    }
    done.value++;
    stored.done = done.value;
  }
  for (const [stem, f] of captions) {
    const ok = paired.has(stem);
    results.value.push({
      name: path(f),
      message: ok
        ? "Подпись сопоставлена"
        : "Нет принятого изображения с таким путём",
      ok,
    });
    done.value++;
  }
  db.images.push(...added);
  if (added.length) {
    props.c.cover ||= added[0].url;
    props.c.updated = now();
  }
  stored.done = done.value;
  stored.status = results.value.some((r) => !r.ok) ? "partial" : "done";
  stored.errors = results.value.filter((r) => !r.ok);
  save();
  busy.value = false;
  finished.value = true;
  toast("Импорт завершён. Добавлено изображений: " + added.length);
}
</script>
<template>
  <h2 id="dialog-title">Импорт исходников</h2>
  <p class="muted">{{ c.name }} · Файлы сохраняются в этом браузере.</p>
  <div
    class="dropzone"
    :class="{ drag }"
    @dragover.prevent="drag = true"
    @dragleave="drag = false"
    @drop.prevent="
      drag = false;
      choose($event.dataTransfer.files);
    "
  >
    <span class="metric-icon violet"><Icon name="Upload" :size="23" /></span>
    <h3>Перетащите сюда файлы</h3>
    <p>JPEG, PNG, WebP и подписи TXT · до {{ db.settings.limit }} МБ на файл</p>
    <div class="actions">
      <button class="primary" :disabled="busy" @click="input.click()">
        Выбрать файлы</button
      ><button class="secondary" :disabled="busy" @click="folder.click()">
        Выбрать папку
      </button>
    </div>
  </div>
  <input
    ref="input"
    type="file"
    multiple
    accept="image/jpeg,image/png,image/webp,.txt"
    hidden
    @change="choose($event.target.files)"
  /><input
    ref="folder"
    type="file"
    multiple
    webkitdirectory
    hidden
    @change="choose($event.target.files)"
  />
  <p v-if="files.length" class="muted">
    Выбрано файлов: {{ files.length
    }}<span v-if="busy"> · Проверено {{ done }}</span>
  </p>
  <div v-if="files.length" class="import-list">
    <div v-for="f in results.length ? results : files" class="spread">
      <span>{{ f.name }}</span
      ><span v-if="f.message" :class="f.ok ? 'good-text' : 'warning-text'">{{
        f.message
      }}</span>
    </div>
  </div>
  <div class="modal-foot">
    <button class="secondary" :disabled="busy" @click="closeDialog">
      {{ finished ? "Закрыть" : "Отмена" }}</button
    ><button
      v-if="!finished"
      class="primary"
      :disabled="busy || !files.length"
      @click="run"
    >
      {{ busy ? "Проверка…" : "Импортировать" }}
    </button>
  </div>
</template>
