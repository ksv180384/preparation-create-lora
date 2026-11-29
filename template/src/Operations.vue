<script setup>
import { computed, ref, reactive } from "vue";
import {
  db,
  active,
  collection,
  imagesOf,
  reviewImages,
  save,
  toast,
  openDialog,
  download,
  resolveImage,
  dateLabel,
} from "./store";
const props = defineProps({ page: String });
const scope = ref(""),
  filter = ref(""),
  tab = ref("Интеграции"),
  checked = reactive({}),
  form = reactive({ ...db.settings });
const names = {
  tasks: ["Центр задач", "Следите за этапами обработки и очередью коллекций."],
  quality: [
    "Аналитика качества",
    "Сводка по сохранённым кадрам и решениям проверки.",
  ],
  settings: [
    "Настройки",
    "Подключения, хранилище и параметры локальной студии.",
  ],
  trash: ["Корзина", "Восстановление и окончательное удаление объектов."],
};
const statuses = {
  paused: "На паузе",
  done: "Завершено",
  running: "В работе",
  canceled: "Отменено",
  partial: "С ошибками",
};
const jobs = computed(() =>
  db.jobs.filter(
    (j) =>
      (!scope.value || j.collection === scope.value) &&
      (!filter.value || j.status === filter.value),
  ),
);
const images = computed(() =>
  active.value
    .filter((c) => !scope.value || c.id === scope.value)
    .flatMap((c) => imagesOf(c.id)),
);
const facts = computed(() => [
  {
    label: "Всего кадров",
    n: images.value.length,
    icon: "Images",
    color: "violet",
  },
  {
    label: "Принято",
    n: images.value.filter((i) => i.status === "accepted").length,
    icon: "CircleCheck",
    color: "green",
  },
  {
    label: "На проверке",
    n: images.value.filter((i) => i.status === "review").length,
    icon: "ScanLine",
    color: "orange",
  },
  {
    label: "С подписями",
    n: images.value.filter((i) => i.caption?.trim()).length,
    icon: "FileText",
    color: "blue",
  },
]);
const trash = computed(() =>
  [
    ["Коллекция", db.collections],
    ["Изображение", db.images],
    ["Версия", db.revisions],
  ].flatMap(([type, values]) =>
    values.filter((x) => x.deleted).map((x) => ({ type, x })),
  ),
);
const signals = computed(() => [
  {
    name: "Возможные дубли",
    n: images.value.filter(
      (i) => i.reason === "Возможный дубль" && i.status === "review",
    ).length,
  },
  {
    name: "Нужна проверка подписи",
    n: images.value.filter((i) => !i.captionReviewed).length,
  },
  {
    name: "Сгенерированная область",
    n: images.value.filter((i) => i.qaPending || i.generated).length,
  },
]);
const resolutions = computed(() => {
  const result = {};
  for (const i of images.value) {
    const label =
      (i.width || (i.id.endsWith("-2") ? 720 : 679)) +
      " × " +
      (i.height || (i.id.endsWith("-2") ? 358 : 380));
    result[label] = (result[label] || 0) + 1;
  }
  return result;
});
function restore(x) {
  x.deleted = false;
  save();
  toast("Объект восстановлен");
}
async function run(j) {
  if (j.status === "running") return;
  const files = imagesOf(j.collection),
    runId = (j.runId || 0) + 1;
  j.runId = runId;
  j.status = "running";
  j.stage = "Проверка доступности изображений";
  j.total = files.length;
  j.done = 0;
  j.errors = [];
  save();
  for (const i of files) {
    if (j.status !== "running" || j.runId !== runId) return;
    try {
      const im = new Image();
      im.src = await resolveImage(i.url);
      await im.decode();
    } catch {
      j.errors.push({ name: i.name, message: "Изображение недоступно" });
    }
    if (j.status !== "running" || j.runId !== runId) return;
    j.done++;
    save();
  }
  if (j.status === "running" && j.runId === runId) {
    j.status = j.errors.length ? "partial" : "done";
    save();
  }
}
function verify(which) {
  try {
    const u = new URL(form[which]);
    if (!["http:", "https:"].includes(u.protocol)) throw Error();
    checked[which] =
      "Формат адреса верен. Проверка сервиса из Python-worker доступна в подключённом приложении.";
  } catch {
    checked[which] = "Введите полный HTTP или HTTPS адрес.";
  }
}
function saveSettings() {
  Object.assign(db.settings, form);
  save();
  toast("Настройки сохранены");
}
function backup() {
  download(
    "lora-studio-settings.json",
    new Blob(
      [
        JSON.stringify(
          { format: "lora-studio-settings-v1", settings: db.settings },
          null,
          2,
        ),
      ],
      { type: "application/json" },
    ),
  );
}
async function readBackup(e) {
  const f = e.target.files?.[0];
  if (!f) return;
  try {
    const data = JSON.parse(await f.text());
    if (data.format !== "lora-studio-settings-v1" || !data.settings)
      throw Error();
    for (const k of Object.keys(form))
      if (typeof data.settings[k] === typeof form[k])
        form[k] = data.settings[k];
    toast("Параметры загружены. Сохраните изменения.");
  } catch {
    toast("Не удалось прочитать файл настроек");
  }
  e.target.value = "";
}
</script>
<template>
  <div class="page-heading">
    <div>
      <h1>{{ names[page][0] }}</h1>
      <p>{{ names[page][1] }}</p>
    </div>
  </div>
  <template v-if="page === 'tasks' || page === 'quality'"
    ><div class="toolbar">
      <select v-model="scope" aria-label="Коллекция">
        <option value="">Все коллекции</option>
        <option v-for="c in active" :value="c.id">{{ c.name }}</option></select
      ><select
        v-if="page === 'tasks'"
        v-model="filter"
        aria-label="Состояние задач"
      >
        <option value="">Все состояния</option>
        <option v-for="(v, k) in statuses" :value="k">{{ v }}</option>
      </select>
    </div></template
  >
  <template v-if="page === 'tasks'"
    ><div v-for="j in jobs" class="panel panel-body spaced">
      <div class="section-heading compact">
        <div class="title-line">
          <span class="metric-icon violet"
            ><Icon :name="j.title.includes('Импорт') ? 'Upload' : 'ScanLine'"
          /></span>
          <div>
            <h3>{{ j.title }}</h3>
            <small class="muted">{{
              collection(j.collection)?.name || "Удалённая коллекция"
            }}</small>
          </div>
        </div>
        <span
          class="pill"
          :class="
            j.status === 'done'
              ? 'accepted'
              : j.status === 'partial'
                ? 'review'
                : 'purple'
          "
          >{{ statuses[j.status] }}</span
        >
      </div>
      <div class="fact">
        <span>{{ j.stage }}</span
        ><b>{{ j.done }} / {{ j.total }}</b>
      </div>
      <progress :value="j.done" :max="j.total || 1"></progress>
      <details v-if="j.errors?.length">
        <summary>Ошибки файлов · {{ j.errors.length }}</summary>
        <div v-for="e in j.errors" class="fact">
          <span>{{ e.name }}</span
          ><span>{{ e.message }}</span>
        </div>
      </details>
      <div v-if="j.status !== 'done'" class="actions">
        <button
          v-if="j.status === 'running'"
          class="secondary"
          @click="
            j.status = 'paused';
            save();
          "
        >
          <Icon name="Pause" />Приостановить</button
        ><button
          v-if="
            j.status === 'paused' ||
            j.status === 'canceled' ||
            (j.status === 'partial' && j.title !== 'Импорт изображений')
          "
          class="secondary"
          @click="run(j)"
        >
          <Icon name="Play" />{{
            j.status === "paused" ? "Продолжить" : "Повторить проверку"
          }}</button
        ><button
          v-if="j.status === 'partial' && j.title === 'Импорт изображений'"
          class="secondary"
          @click="openDialog('import', { c: collection(j.collection) })"
        >
          Выбрать файлы повторно</button
        ><button
          v-if="['running', 'paused'].includes(j.status)"
          class="text-btn"
          @click="
            j.status = 'canceled';
            save();
          "
        >
          Отменить задачу
        </button>
      </div>
    </div>
    <div v-if="!jobs.length" class="empty">
      <Icon name="ListChecks" />
      <h3>Задач по фильтру нет</h3>
    </div></template
  >
  <template v-else-if="page === 'quality'"
    ><div class="metrics">
      <div v-for="f in facts" class="metric">
        <span :class="['metric-icon', f.color]"><Icon :name="f.icon" /></span>
        <div>
          <strong>{{ f.n }}</strong
          ><span>{{ f.label }}</span>
        </div>
      </div>
    </div>
    <div class="two-col">
      <div class="panel panel-body">
        <h2>Пригодность кадров</h2>
        <div
          v-for="(label, status) in {
            accepted: 'Принято',
            review: 'На проверке',
            excluded: 'Исключено',
          }"
          class="chart-row"
        >
          <div class="spread">
            <span>{{ label }}</span
            ><b>{{ images.filter((i) => i.status === status).length }}</b>
          </div>
          <progress
            :value="images.filter((i) => i.status === status).length"
            :max="images.length || 1"
          ></progress>
        </div>
      </div>
      <div class="panel panel-body">
        <h2>Разрешения</h2>
        <div v-for="(n, label) in resolutions" class="chart-row">
          <div class="spread">
            <span>{{ label }} px</span><b>{{ n }}</b>
          </div>
          <progress :value="n" :max="images.length || 1"></progress>
        </div>
        <p v-if="!images.length" class="muted">Нет изображений для анализа.</p>
      </div>
      <div class="panel panel-body">
        <h2>Сигналы качества</h2>
        <div v-for="s in signals" class="fact">
          <span>{{ s.name }}</span
          ><b>{{ s.n }}</b>
        </div>
        <a class="text-btn" href="#/review">Открыть очередь проверки</a>
      </div>
      <div class="panel panel-body">
        <h2>Покрытие ракурсов и поз</h2>
        <p class="muted">
          Для распределения по ракурсам нужны результаты разметки кадров. В
          демоколлекциях эти признаки ещё не определены.
        </p>
      </div>
    </div></template
  >
  <template v-else-if="page === 'settings'"
    ><div class="tabs">
      <button
        v-for="t in ['Интеграции', 'Хранилище', 'Диагностика']"
        :class="{ selected: tab === t }"
        @click="tab = t"
      >
        {{ t }}
      </button>
    </div>
    <form class="panel panel-body form-panel" @submit.prevent="saveSettings">
      <template v-if="tab === 'Интеграции'"
        ><div class="section-heading compact">
          <h2>LM Studio</h2>
          <span class="pill neutral">Не подключено</span>
        </div>
        <label class="field"
          >Адрес сервиса<input
            type="url"
            required
            v-model="form.lm"
            @input="checked.lm = ''" /></label
        ><label class="field"
          >Vision-модель<input
            v-model="form.model"
            placeholder="Идентификатор загруженной модели" /></label
        ><button type="button" class="secondary" @click="verify('lm')">
          <Icon name="Workflow" />Проверить адрес
        </button>
        <p class="muted" v-if="checked.lm">{{ checked.lm }}</p>
        <hr />
        <div class="section-heading compact">
          <h2>ComfyUI</h2>
          <span class="pill neutral">Не подключено</span>
        </div>
        <label class="field"
          >Адрес сервиса<input
            type="url"
            required
            v-model="form.comfy"
            @input="checked.comfy = ''" /></label
        ><label class="field"
          >Workflow<select v-model="form.workflow">
            <option value="">Нет зарегистрированных workflow</option>
          </select></label
        ><button type="button" class="secondary" @click="verify('comfy')">
          <Icon name="Workflow" />Проверить адрес
        </button>
        <p v-if="checked.comfy" class="muted">{{ checked.comfy }}</p></template
      >
      <template v-else-if="tab === 'Хранилище'"
        ><h2>Хранилище и лимиты</h2>
        <label class="field"
          >Имя корня библиотеки<input v-model="form.storage" required
        /></label>
        <div class="two-col">
          <label class="field"
            >Размер файла, МБ<input
              type="number"
              required
              min="1"
              max="50"
              v-model.number="form.limit" /></label
          ><label class="field"
            >Разрешение, Мп<input
              type="number"
              required
              min="1"
              max="50"
              v-model.number="form.mp"
          /></label>
        </div>
        <div class="callout">
          Демоколлекции и пользовательские правки хранятся в этом браузере.
          Файлы импорта сохраняются в IndexedDB.
        </div></template
      >
      <template v-else
        ><h2>Состояние среды</h2>
        <div
          v-for="pair in [
            ['Интерфейс', 'Локальный шаблон'],
            ['API и worker', 'Нет подключения'],
            ['Общий GPU-слот', 'Нет телеметрии'],
            ['Realtime', 'Нет подключения'],
          ]"
          class="fact"
        >
          <span>{{ pair[0] }}</span
          ><b>{{ pair[1] }}</b>
        </div>
        <hr />
        <h3>Резервная копия настроек</h3>
        <p class="muted">
          JSON содержит параметры подключений и лимиты. Изображения хранятся
          отдельно.
        </p>
        <div class="actions">
          <button type="button" class="secondary" @click="backup">
            <Icon name="Download" />Скачать JSON</button
          ><label class="secondary file-picker"
            ><Icon name="Upload" />Загрузить JSON<input
              type="file"
              accept=".json"
              @change="readBackup"
          /></label></div
      ></template>
      <div class="actions">
        <button class="primary" type="submit">Сохранить настройки</button>
      </div>
    </form></template
  >
  <template v-else
    ><div v-if="!trash.length" class="empty">
      <span class="metric-icon violet"><Icon name="Trash2" /></span>
      <h3>Корзина пуста</h3>
      <p>Здесь появятся удалённые коллекции, изображения и версии.</p>
      <a href="#/library" class="secondary">К библиотеке</a>
    </div>
    <div v-else class="panel rows-panel">
      <div v-for="row in trash" class="data-row">
        <span class="metric-icon violet"
          ><Icon :name="row.type === 'Изображение' ? 'Image' : 'Folder'"
        /></span>
        <div class="row-main">
          <h3>{{ row.x.name }}</h3>
          <small>{{ row.type }} · {{ dateLabel(row.x.deleted) }}</small>
        </div>
        <button class="secondary" @click="restore(row.x)">
          <Icon name="ArchiveRestore" />Восстановить</button
        ><button
          class="icon-btn"
          aria-label="Удалить навсегда"
          @click="openDialog('purge', { row })"
        >
          <Icon name="Trash2" />
        </button>
      </div></div
  ></template>
</template>
