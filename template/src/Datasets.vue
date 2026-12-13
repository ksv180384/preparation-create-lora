<script setup>
import { ref, computed, watch } from "vue";
import {
  db,
  active,
  collection,
  imagesOf,
  activeSetItems,
  checkSet,
  profiles,
  dateLabel,
  bytes,
  uid,
  now,
  go,
  openDialog,
  save,
  toast,
} from "./store";
import { zip, exportFiles } from "./export";
const props = defineProps({ page: String, id: String, scope: String });
const scope = ref(props.scope || ""),
  phase = ref("Состав"),
  checked = ref(""),
  busy = ref(false),
  strategy = ref("Сбалансированный"),
  compare = ref(false),
  other = ref("");
const drafts = computed(() =>
  db.sets.filter(
    (s) =>
      !s.deleted &&
      active.value.some((c) => c.id === s.collection) &&
      (!scope.value || s.collection === scope.value),
  ),
);
const revisions = computed(() =>
  db.revisions.filter(
    (r) =>
      !r.deleted &&
      collection(r.collection) &&
      !collection(r.collection).deleted &&
      (!scope.value || r.collection === scope.value),
  ),
);
const s = computed(() => db.sets.find((x) => x.id === props.id)),
  source = computed(() => (s.value ? imagesOf(s.value.collection) : []));
const checks = computed(() => (s.value ? checkSet(s.value) : []));
const signature = computed(() =>
  s.value ? JSON.stringify([s.value, activeSetItems(s.value)]) : "",
);
const comparable = computed(() =>
  db.sets.filter(
    (x) =>
      !x.deleted &&
      x.collection === s.value?.collection &&
      x.id !== s.value?.id,
  ),
);
const compared = computed(() => db.sets.find((x) => x.id === other.value));
const displayNames = {
  accepted: "Принято",
  review: "Нужна проверка",
  excluded: "Исключено",
};
function touch() {
  s.value.updated = now();
  save();
}
function toggle(i) {
  const set = s.value;
  if (set.items.includes(i.id)) {
    set.items = set.items.filter((id) => id !== i.id);
    set.pinned = set.pinned.filter((id) => id !== i.id);
  } else set.items.push(i.id);
  touch();
}
function pin(i) {
  if (!s.value.items.includes(i.id)) return;
  s.value.pinned = s.value.pinned.includes(i.id)
    ? s.value.pinned.filter((id) => id !== i.id)
    : [...s.value.pinned, i.id];
  touch();
}
const proposed = computed(() => {
  if (!s.value) return [];
  const eligible = source.value.filter(
    (i) => i.status === "accepted" && !i.qaPending,
  );
  const count = Math.min(
    eligible.length,
    strategy.value === "Компактный"
      ? 1
      : strategy.value === "Сбалансированный"
        ? Math.ceil(eligible.length * 0.7)
        : eligible.length,
  );
  const pinned = eligible.filter((i) => s.value.pinned.includes(i.id)),
    remaining = eligible.filter((i) => !s.value.pinned.includes(i.id));
  return [...pinned, ...remaining.slice(0, Math.max(0, count - pinned.length))];
});
function publish() {
  if (checked.value !== signature.value || checks.value.some((x) => !x.ok))
    return;
  const set = s.value,
    version = db.revisions.filter((r) => r.set === set.id).length + 1;
  const revision = {
    id: uid(),
    set: set.id,
    collection: set.collection,
    version,
    name: set.name,
    profile: set.profile,
    goal: set.goal,
    trigger: set.trigger,
    created: now(),
    items: JSON.parse(JSON.stringify(activeSetItems(set))),
  };
  db.revisions.unshift(revision);
  save();
  go("exports");
  toast("Опубликована версия " + version);
}
function fork(r) {
  const set = {
    id: uid(),
    collection: r.collection,
    name: r.name + " · новая версия",
    trigger: r.trigger,
    goal: r.goal || "Персонаж",
    profile: r.profile,
    items: r.items.map((i) => i.id),
    pinned: [],
    updated: now(),
  };
  db.sets.unshift(set);
  save();
  go("dataset", set.id);
}
async function output(r, folder = false) {
  if (busy.value) return;
  busy.value = true;
  try {
    let size, path;
    if (folder) {
      const root = await window.showDirectoryPicker({ mode: "readwrite" }),
        dirname = "dataset-" + r.id.slice(0, 8) + "-" + uid().slice(0, 8),
        entries = await exportFiles(r);
      const dest = await root.getDirectoryHandle(dirname, { create: true });
      size = 0;
      for (const [name, data] of Object.entries(entries)) {
        const handle = await dest.getFileHandle(name, { create: true }),
          writer = await handle.createWritable();
        await writer.write(data);
        await writer.close();
        size += data.byteLength;
      }
      path = root.name + "/" + dirname;
    } else {
      size = await zip(r);
      path = "dataset-" + r.id + ".zip";
    }
    db.exports.unshift({
      id: uid(),
      revision: r.id,
      path,
      format: folder ? "Папка" : "ZIP",
      size,
      created: now(),
    });
    save();
    toast(
      folder ? "Файлы сохранены в папку" : "ZIP подготовлен для скачивания",
    );
  } catch (e) {
    if (e.name !== "AbortError") toast("Ошибка экспорта: " + e.message);
  } finally {
    busy.value = false;
  }
}
const canPickFolder = typeof window.showDirectoryPicker === "function";
</script>
<template>
  <template v-if="page === 'dataset' && s">
    <div class="page-heading">
      <div>
        <a class="back" href="#/datasets"
          ><Icon name="ChevronLeft" :size="15" />Наборы данных</a
        >
        <h1>{{ s.name }}</h1>
        <p>{{ collection(s.collection).name }} · Черновик</p>
      </div>
      <button
        class="primary"
        @click="
          phase = 'Публикация';
          checked = signature;
        "
      >
        <Icon name="FileCheck2" />Проверить набор
      </button>
    </div>
    <div class="tabs">
      <button
        v-for="t in ['Состав', 'Параметры', 'Публикация']"
        :class="{ selected: phase === t }"
        @click="phase = t"
      >
        {{ t }}
      </button>
    </div>
    <template v-if="phase === 'Состав'"
      ><div class="panel panel-body">
        <div class="section-heading compact">
          <div>
            <h2>Предложение состава</h2>
            <p class="muted">Учитываются принятые и закреплённые кадры.</p>
          </div>
          <select v-model="strategy" aria-label="Стратегия отбора">
            <option>Компактный</option>
            <option>Сбалансированный</option>
            <option>Разнообразный</option>
          </select>
        </div>
        <div class="spread">
          <span
            >{{ proposed.length }} из {{ source.length }} кадров в
            предложении</span
          ><button
            class="secondary"
            @click="
              s.items = proposed.map((i) => i.id);
              s.pinned = s.pinned.filter((id) => s.items.includes(id));
              touch();
              toast('Состав обновлён');
            "
          >
            Применить состав
          </button>
        </div>
      </div>
      <div class="section-heading">
        <h2>
          Кадры набора <span class="count">{{ s.items.length }}</span>
        </h2>
        <button class="secondary" @click="compare = !compare">
          <Icon name="GitCompareArrows" />Сравнить
        </button>
      </div>
      <div v-if="compare" class="panel panel-body">
        <label v-if="comparable.length" class="field"
          >Второй набор<select v-model="other">
            <option value="">Выберите набор</option>
            <option v-for="x in comparable" :value="x.id">{{ x.name }}</option>
          </select></label
        >
        <p v-else class="muted">
          Для сравнения нужен второй набор этой коллекции.
        </p>
        <div v-if="compared" class="fact">
          <span
            >Общих кадров:
            {{
              s.items.filter((id) => compared.items.includes(id)).length
            }}</span
          ><span
            >Только здесь:
            {{
              s.items.filter((id) => !compared.items.includes(id)).length
            }}</span
          ><span
            >Только во втором:
            {{
              compared.items.filter((id) => !s.items.includes(id)).length
            }}</span
          >
        </div>
      </div>
      <div class="gallery-grid">
        <article v-for="i in source" class="gallery-card">
          <a :href="'#/editor/' + i.id" class="thumb"
            ><Picture :src="i.url" :alt="i.name" /></a
          ><label class="check-overlay"
            ><input
              type="checkbox"
              :checked="s.items.includes(i.id)"
              :disabled="i.status !== 'accepted' && !s.items.includes(i.id)"
              :aria-label="'Включить ' + i.name"
              @change="toggle(i)"
          /></label>
          <div class="card-content">
            <a :href="'#/editor/' + i.id" class="file-name">{{ i.name }}</a>
            <div class="spread">
              <span :class="['pill', i.status]">{{
                displayNames[i.status]
              }}</span
              ><button
                class="icon-btn"
                :class="{ chosen: s.pinned.includes(i.id) }"
                :disabled="!s.items.includes(i.id)"
                :aria-pressed="s.pinned.includes(i.id)"
                :aria-label="'Закрепить ' + i.name"
                @click="pin(i)"
              >
                <Icon name="Pin" :size="15" />
              </button>
            </div>
          </div>
        </article></div
    ></template>
    <div v-else-if="phase === 'Параметры'" class="panel panel-body form-panel">
      <h2>Параметры набора</h2>
      <label class="field"
        >Название<input
          v-model.trim="s.name"
          required
          @change="
            s.name ||= 'Набор данных';
            touch();
          " /></label
      ><label class="field"
        >Профиль подготовки<select v-model="s.profile" @change="touch">
          <option v-for="p in profiles">{{ p }}</option>
        </select></label
      >
      <div class="callout">
        Профили тренеров ожидают проверки. Для публикации доступен универсальный
        экспорт.
      </div>
      <label class="field"
        >Цель<select v-model="s.goal" @change="touch">
          <option>Персонаж</option>
          <option>Одежда</option>
          <option>Стиль</option>
        </select></label
      ><label class="field"
        >Триггер<input v-model="s.trigger" @change="touch" /></label
      ><label class="field"
        >Формат подписей<select v-model="s.captionFormat" @change="touch">
          <option value="">Естественные предложения</option>
          <option>Теги</option>
        </select></label
      >
    </div>
    <div v-else class="panel panel-body form-panel">
      <h2>Проверка перед публикацией</h2>
      <p class="muted">
        Версия зафиксирует выбранные изображения и тексты подписей.
      </p>
      <template v-if="checked === signature"
        ><div v-for="x in checks" class="check-row">
          <Icon
            :class="x.ok ? 'good-text' : 'warning-text'"
            :name="x.ok ? 'CircleCheck' : 'CircleAlert'"
          />
          <div>
            <strong>{{ x.name }}</strong
            ><small>{{ x.detail }}</small>
          </div>
          <b :class="x.ok ? 'good-text' : 'warning-text'">{{
            x.ok ? "Готово" : "Исправить"
          }}</b>
        </div></template
      >
      <div class="actions">
        <button class="secondary" @click="checked = signature">
          Выполнить проверку</button
        ><button
          class="primary"
          :disabled="checked !== signature || checks.some((x) => !x.ok)"
          @click="publish"
        >
          <Icon name="Package" />Опубликовать версию
        </button>
      </div>
    </div>
  </template>
  <template v-else>
    <div class="page-heading" :class="{ embedded: scope && props.scope }">
      <div>
        <h1 v-if="!props.scope">
          {{ page === "exports" ? "Экспорты" : "Наборы данных" }}
        </h1>
        <h2 v-else>
          {{
            page === "exports" ? "Опубликованные версии" : "Наборы коллекции"
          }}
        </h2>
        <p>
          {{
            page === "exports"
              ? "Зафиксированные версии, состав и файлы для обучения."
              : "Состав, параметры подготовки и версии ваших датасетов."
          }}
        </p>
      </div>
      <button
        v-if="page === 'datasets'"
        class="primary"
        @click="openDialog('newset', { c: collection(scope) })"
      >
        <Icon name="Plus" />Создать набор
      </button>
    </div>
    <div v-if="!props.scope" class="toolbar">
      <select v-model="scope" aria-label="Фильтр коллекций">
        <option value="">Все коллекции</option>
        <option v-for="c in active" :value="c.id">{{ c.name }}</option>
      </select>
    </div>
    <template v-if="page === 'datasets'"
      ><div v-if="drafts.length" class="panel rows-panel">
        <a
          v-for="x in drafts"
          :key="x.id"
          class="data-row"
          :href="'#/dataset/' + x.id"
          ><Picture
            class="row-photo"
            :src="collection(x.collection).cover"
            alt="" />
          <div class="row-main">
            <h3>{{ x.name }}</h3>
            <small>{{ collection(x.collection).name }} · {{ x.profile }}</small>
          </div>
          <span>{{ x.items.length }} изобр.</span
          ><span class="pill purple">Черновик</span
          ><Icon name="ChevronRight" :size="17"
        /></a>
      </div>
      <div v-else class="empty">
        <Icon name="Layers3" :size="34" />
        <h3>Наборов пока нет</h3>
        <p>Соберите первый черновик из принятых кадров.</p>
      </div></template
    >
    <template v-else
      ><div v-if="!revisions.length" class="empty">
        <Icon name="PackageOpen" :size="34" />
        <h3>Пока нет опубликованных версий</h3>
        <p>Откройте набор и выполните проверку перед публикацией.</p>
        <a class="secondary" href="#/datasets">К наборам данных</a>
      </div>
      <div v-for="r in revisions" :key="r.id" class="panel panel-body spaced">
        <div class="section-heading compact">
          <div>
            <span class="pill accepted">Версия {{ r.version }}</span>
            <h2>{{ r.name }}</h2>
            <p class="muted">
              {{ collection(r.collection)?.name }} · {{ r.items.length }} изобр.
              · {{ dateLabel(r.created) }}
            </p>
          </div>
          <button
            class="icon-btn"
            aria-label="Переместить версию в корзину"
            @click="openDialog('trashrevision', { r })"
          >
            <Icon name="Trash2" />
          </button>
        </div>
        <details>
          <summary>Состав версии</summary>
          <div v-for="i in r.items" class="fact">
            <span>{{ i.name }}</span
            ><span>+ TXT</span>
          </div>
        </details>
        <div class="actions">
          <button class="primary" :disabled="busy" @click="output(r)">
            <Icon name="Download" />Скачать ZIP</button
          ><button
            v-if="canPickFolder"
            class="secondary"
            :disabled="busy"
            @click="output(r, true)"
          >
            <Icon name="Folder" />В папку</button
          ><button class="secondary" @click="fork(r)">
            <Icon name="Copy" />В новый черновик
          </button>
        </div>
        <div
          v-for="e in db.exports.filter((e) => e.revision === r.id)"
          class="fact"
        >
          <span>{{ e.path }}</span
          ><b>{{ bytes(e.size) }}</b>
        </div>
      </div></template
    >
  </template>
</template>
