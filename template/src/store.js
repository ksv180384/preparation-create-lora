import { computed, reactive, ref } from "vue";

export const catalog = [
  [
    "tokyo",
    "Неоновый Токио",
    "Фото",
    "Неоновые улицы и ночное освещение",
    "neon_tokyo",
    "neon-lit street in Tokyo at night",
  ],
  [
    "akira",
    "Акира",
    "Иллюстрации",
    "Персонаж в разных ракурсах",
    "akira",
    "illustrated portrait of a silver-haired character",
  ],
  [
    "alpine",
    "Альпийские вершины",
    "Фото",
    "Горный ландшафт и естественный свет",
    "alpine",
    "mountain peaks in warm natural light",
  ],
  [
    "concrete",
    "Бетон и свет",
    "Фото",
    "Архитектура и геометрия пространства",
    "concrete",
    "brutalist concrete architecture under daylight",
  ],
  [
    "flora",
    "Ботанический атлас",
    "Смешанные",
    "Формы и фактуры растений",
    "flora",
    "detailed botanical foliage",
  ],
  [
    "analog",
    "Плёночные портреты",
    "Фото",
    "Портретная съёмка на плёнку",
    "analog",
    "film portrait in soft light",
  ],
];
export const profiles = [
  "universal-image-caption-v1",
  "flux1",
  "flux2-dev",
  "flux2-klein-4b",
  "flux2-klein-9b",
  "flux3-image-klein",
  "z-image-turbo",
  "qwen-image",
];
export const kinds = ["Фото", "Иллюстрации", "Смешанные"];
export const reasons = [
  "Проверить пригодность",
  "Сходство с эталоном",
  "Возможный дубль",
  "Неполная маска",
  "Риск продолжения тела",
  "Новая фигура",
  "Неподтверждённая генерация",
];
const key = "lora-studio-template.v1";
export const uid = () =>
  crypto.randomUUID?.() || Math.random().toString(36).slice(2);
export const now = () => new Date().toISOString();
export const fmt = (value) => new Intl.NumberFormat("ru-RU").format(value);
export const dateLabel = (value) =>
  new Date(value)
    .toLocaleDateString("ru-RU", { day: "numeric", month: "short" })
    .replace(/\.$/, "");
export const bytes = (n) =>
  n >= 1048576
    ? (n / 1048576).toFixed(1) + " МБ"
    : Math.max(1, Math.round(n / 1024)) + " КБ";
const img = (id, n) => "assets/covers/" + id + (n === 2 ? "-2" : "") + ".webp";
function seed() {
  const collections = catalog.map(
    ([id, name, type, description, trigger], i) => ({
      id,
      name,
      type,
      description,
      trigger,
      cover: img(id, 1),
      favorite: i === 1 || i === 2,
      updated: new Date(Date.UTC(2026, 10, 26 - i, 12)).toISOString(),
    }),
  );
  const images = catalog.flatMap(([id, , , , trigger, caption], i) =>
    [1, 2].map((n) => ({
      id: id + "-" + n,
      collection: id,
      name: trigger + "_" + String(n).padStart(3, "0") + ".webp",
      url: img(id, n),
      status: n === 2 && i < 4 ? "review" : "accepted",
      reason: n === 2 ? reasons[i % 3] : "",
      caption: trigger + ", " + caption,
      locked: false,
      goal: id === "akira" || id === "analog" ? "Персонаж" : "Стиль",
      geometry: "Исходные пропорции",
      strokes: [],
      zoom: 1,
      captionReviewed: true,
    })),
  );
  const sets = ["tokyo", "akira", "alpine"].map((id, i) => ({
    id: "set-" + id,
    collection: id,
    name: ["Ночной город", "Портреты Акиры", "Горный свет"][i],
    profile: profiles[0],
    trigger: collections[i].trigger,
    goal: i === 1 ? "Персонаж" : "Стиль",
    items: [id + "-1"],
    pinned: [],
    updated: collections[i].updated,
  }));
  const example = images.find((i) => i.id === "alpine-2");
  Object.assign(example, {
    url: "assets/covers/alpine-2-source.webp",
    width: 576,
    height: 358,
    reason: "Неподтверждённая генерация",
    qaPending: true,
    qa: {
      preview: img("alpine", 2),
      state: "pending",
      width: 720,
      height: 358,
      retained: [72, 0, 576, 358],
      pixelMatch: true,
    },
  });
  images.find((i) => i.id === "akira-1").suggestion =
    "akira, illustrated portrait of a silver-haired character against a warm evening sky";
  const sampleSet = sets[2];
  const sampleRevision = {
    id: "alpine-v1",
    set: sampleSet.id,
    collection: "alpine",
    version: 1,
    name: sampleSet.name,
    profile: profiles[0],
    goal: sampleSet.goal,
    trigger: sampleSet.trigger,
    created: sampleSet.updated,
    items: [
      JSON.parse(JSON.stringify(images.find((i) => i.id === "alpine-1"))),
    ],
  };
  return {
    collections,
    images,
    sets,
    revisions: [sampleRevision],
    exports: [],
    jobs: [
      {
        id: "job-2",
        collection: "akira",
        title: "Проверка исходников",
        stage: "Проверка файлов",
        status: "paused",
        done: 1,
        total: 2,
      },
      {
        id: "job-1",
        collection: "tokyo",
        title: "Импорт изображений",
        stage: "Импорт",
        status: "done",
        done: 2,
        total: 2,
      },
    ],
    settings: {
      lm: "http://host.docker.internal:1234",
      comfy: "http://host.docker.internal:8188",
      model: "",
      workflow: "",
      storage: "library",
      limit: 50,
      mp: 50,
      parallel: 3,
    },
  };
}
let initial;
try {
  initial = JSON.parse(localStorage.getItem(key) || "null");
} catch {}
export const db = reactive(initial || seed());
export const notice = ref("");
let timer;
export function toast(message) {
  notice.value = message;
  clearTimeout(timer);
  timer = setTimeout(() => (notice.value = ""), 3400);
}
export function save() {
  try {
    localStorage.setItem(key, JSON.stringify(db));
    return true;
  } catch {
    toast("Недостаточно места для сохранения в браузере");
    return false;
  }
}
export const active = computed(() =>
  db.collections.filter((c) => !c.deleted && !c.archived),
);
export const imagesOf = (id) =>
  db.images.filter((i) => i.collection === id && !i.deleted);
export const collection = (id) => db.collections.find((c) => c.id === id);
export function coverOf(c) {
  const available = imagesOf(c?.id);
  return (available.find((i) => i.url === c?.cover) || available[0])?.url || "";
}
export const reviewImages = computed(() =>
  db.images.filter(
    (i) =>
      !i.deleted &&
      i.status === "review" &&
      active.value.some((c) => c.id === i.collection),
  ),
);
export const currentHash = ref(location.hash.slice(1) || "/library");
window.addEventListener("hashchange", () => {
  currentHash.value = location.hash.slice(1) || "/library";
});
export const route = computed(() =>
  currentHash.value.split("/").filter(Boolean),
);
export function go(...parts) {
  location.hash = "/" + parts.filter(Boolean).map(encodeURIComponent).join("/");
}
export const dialog = ref(null);
export function openDialog(kind, data = {}) {
  dialog.value = { kind, ...data };
}
export function closeDialog() {
  dialog.value = null;
}
export const galleryState = reactive({});
export function viewFor(id) {
  galleryState[id] ||= {
    filter: "Все",
    selected: [],
    sort: "name",
    size: "normal",
    q: "",
    scroll: 0,
  };
  return galleryState[id];
}
export function activeSetItems(s) {
  return s.items
    .map((id) => db.images.find((i) => i.id === id && !i.deleted))
    .filter(Boolean);
}
export function checkSet(s) {
  const items = activeSetItems(s);
  return [
    {
      name: "Состав набора",
      detail: items.length + " изображений",
      ok: items.length > 0 && items.length === s.items.length,
    },
    {
      name: "Решения проверки",
      detail: "Каждый кадр принят",
      ok: items.every((i) => i.status === "accepted" && !i.qaPending),
    },
    {
      name: "Подписи TXT",
      detail: "Текст подтверждён для текущей геометрии",
      ok: items.every((i) => i.caption?.trim() && i.captionReviewed),
    },
    {
      name: "Геометрия экспорта",
      detail: "Исходные пропорции, без изменений пикселей",
      ok: items.every(
        (i) =>
          (!i.geometry || i.geometry === "Исходные пропорции") &&
          !i.strokes?.length,
      ),
    },
    {
      name: "Профиль",
      detail: "Доступна универсальная папка изображений и подписей",
      ok: s.profile === profiles[0],
    },
  ];
}
const objectUrls = new Map();
let blobDB;
async function storage() {
  return (blobDB ||= new Promise((resolve, reject) => {
    const req = indexedDB.open("lora-studio-template-files", 1);
    req.onupgradeneeded = () => req.result.createObjectStore("files");
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  }));
}
export async function storeFile(id, file) {
  const database = await storage();
  await new Promise((resolve, reject) => {
    const tx = database.transaction("files", "readwrite");
    tx.objectStore("files").put(file, id);
    tx.oncomplete = resolve;
    tx.onerror = tx.onabort = () => reject(tx.error);
  });
  objectUrls.set(id, URL.createObjectURL(file));
}
export async function removeFile(id) {
  const database = await storage();
  await new Promise((resolve, reject) => {
    const tx = database.transaction("files", "readwrite");
    tx.objectStore("files").delete(id);
    tx.oncomplete = resolve;
    tx.onerror = tx.onabort = () => reject(tx.error);
  });
  if (objectUrls.has(id)) URL.revokeObjectURL(objectUrls.get(id));
  objectUrls.delete(id);
}
export async function fileBlob(id) {
  const database = await storage();
  return new Promise((resolve, reject) => {
    const req = database.transaction("files").objectStore("files").get(id);
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
}
export async function resolveImage(src) {
  if (!src?.startsWith("local:")) return src || "";
  const id = src.slice(6);
  if (!objectUrls.has(id)) {
    const file = await fileBlob(id);
    if (file) objectUrls.set(id, URL.createObjectURL(file));
  }
  return objectUrls.get(id) || "";
}
export function download(name, blob) {
  const url = URL.createObjectURL(blob),
    a = document.createElement("a");
  a.href = url;
  a.download = name;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 30000);
}
