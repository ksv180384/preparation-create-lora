<script setup>
import { ref, computed, onMounted, nextTick } from "vue";
import {
  db,
  dialog,
  closeDialog,
  openDialog,
  active,
  collection,
  imagesOf,
  removeFile,
  coverOf,
  go,
  kinds,
  profiles,
  uid,
  now,
  save,
  toast,
} from "./store";
import ImportFiles from "./ImportFiles.vue";
const d = dialog.value,
  kind = d.kind,
  c = d.c,
  box = ref(),
  input = ref(),
  q = ref(""),
  err = ref("");
const name = ref(kind === "rename" ? c.name : ""),
  type = ref(c?.type || "Фото"),
  desc = ref(c?.description || ""),
  coll = ref(c?.id || active.value[0]?.id || ""),
  trigger = ref(c?.trigger || ""),
  goal = ref("Персонаж"),
  reason = ref(""),
  number = ref(1);
const links = [
  ["Библиотека", "library", "LibraryBig"],
  ["Наборы данных", "datasets", "Layers3"],
  ["На проверку", "review", "ScanLine"],
  ["Экспорты", "exports", "PackageOpen"],
  ["Центр задач", "tasks", "ListChecks"],
  ["Аналитика", "quality", "ChartNoAxesColumn"],
  ["Настройки", "settings", "Settings2"],
  ["Корзина", "trash", "Trash2"],
];
const results = computed(() => {
  const term = q.value.trim().toLowerCase(),
    all = [
      ...active.value.map((c) => ({
        name: c.name,
        sub: "Коллекция",
        url: ["collection", c.id],
        src: coverOf(c),
        icon: "Folder",
      })),
      ...db.sets
        .filter(
          (s) => !s.deleted && active.value.some((c) => c.id === s.collection),
        )
        .map((s) => ({
          name: s.name,
          sub: "Набор данных",
          url: ["dataset", s.id],
          icon: "Layers3",
        })),
      ...links.map(([name, id, icon]) => ({
        name,
        sub: "Раздел студии",
        url: [id],
        icon,
      })),
    ];
  return all
    .filter((x) => !term || x.name.toLowerCase().includes(term))
    .slice(0, term ? 16 : 6);
});
const titles = {
  collection: "Новая коллекция",
  rename: "Параметры коллекции",
  manage: c?.name,
  search: "Поиск по студии",
  newset: "Новый набор данных",
  detection: "Исправить детекцию",
  trashimages: "Переместить кадры в корзину?",
  trashcollection: "Переместить коллекцию в корзину?",
  trashrevision: "Переместить версию в корзину?",
  purge: "Удалить навсегда?",
};
const purgeBlock = computed(() => {
  if (kind !== "purge") return "";
  const { type, x } = d.row;
  if (
    type === "Коллекция" &&
    (db.images.some((i) => i.collection === x.id) ||
      db.sets.some((s) => s.collection === x.id) ||
      db.revisions.some((r) => r.collection === x.id))
  )
    return "Коллекция содержит связанные изображения или наборы.";
  if (
    type === "Изображение" &&
    (db.sets.some((s) => s.items.includes(x.id)) ||
      db.revisions.some((r) => r.items.some((i) => i.id === x.id)))
  )
    return "Изображение используется в наборе или опубликованной версии.";
  if (type === "Версия" && db.exports.some((e) => e.revision === x.id))
    return "С версией связан сохранённый экспорт.";
  return "";
});
async function submit() {
  err.value = "";
  if (["collection", "rename", "newset"].includes(kind) && !name.value.trim()) {
    err.value = "Введите название.";
    return;
  }
  if (kind === "collection" || kind === "rename") {
    if (
      db.collections.some(
        (x) =>
          !x.deleted &&
          x.id !== c?.id &&
          x.name.toLowerCase() === name.value.trim().toLowerCase(),
      )
    ) {
      err.value = "Коллекция с таким названием уже есть.";
      return;
    }
    const item = kind === "rename" ? c : { id: uid(), favorite: false };
    Object.assign(item, {
      name: name.value.trim(),
      type: type.value,
      description: desc.value.trim(),
      updated: now(),
    });
    if (kind === "collection") db.collections.unshift(item);
    save();
    closeDialog();
    if (kind === "collection") go("collection", item.id);
    toast(kind === "rename" ? "Коллекция обновлена" : "Коллекция создана");
    return;
  }
  if (kind === "newset") {
    if (!coll.value) {
      err.value = "Сначала создайте коллекцию.";
      return;
    }
    const ids =
      d.ids ||
      imagesOf(coll.value)
        .filter((i) => i.status === "accepted")
        .map((i) => i.id);
    const acceptedIds = imagesOf(coll.value)
      .filter((i) => ids.includes(i.id) && i.status === "accepted")
      .map((i) => i.id);
    const set = {
      id: uid(),
      collection: coll.value,
      name: name.value.trim(),
      profile: profiles[0],
      trigger: trigger.value.trim(),
      goal: goal.value,
      items: acceptedIds,
      pinned: [],
      updated: now(),
    };
    db.sets.unshift(set);
    save();
    closeDialog();
    go("dataset", set.id);
    toast("Черновик создан");
    return;
  }
  if (kind === "detection") {
    if (!reason.value.trim()) {
      err.value = "Укажите причину исправления.";
      return;
    }
    Object.assign(d.item, {
      personCount: number.value,
      decisionReason: reason.value.trim(),
      status:
        number.value >= 2 && (d.item.goal || "Персонаж") === "Персонаж"
          ? "excluded"
          : "review",
      reason: "Проверить пригодность",
    });
    save();
    closeDialog();
    toast("Ручное решение сохранено");
    return;
  }
  if (kind === "trashimages") {
    d.ids.forEach((id) => {
      const i = db.images.find((i) => i.id === id);
      if (i) i.deleted = now();
    });
    d.ui.selected = [];
  }
  if (kind === "trashcollection") c.deleted = now();
  if (kind === "trashrevision") d.r.deleted = now();
  if (kind === "purge") {
    if (purgeBlock.value) return;
    const { x, type } = d.row,
      list =
        type === "Коллекция"
          ? db.collections
          : type === "Изображение"
            ? db.images
            : db.revisions;
    if (type === "Изображение" && x.url?.startsWith("local:")) {
      try {
        await removeFile(x.id);
      } catch {
        err.value = "Не удалось удалить файл из локального хранилища.";
        return;
      }
    }
    const index = list.findIndex((i) => i.id === x.id);
    if (index >= 0) list.splice(index, 1);
  }
  save();
  closeDialog();
  if (kind === "trashcollection") go("library");
  toast(kind === "purge" ? "Объект удалён" : "Перемещено в корзину");
}
function follow(parts) {
  closeDialog();
  go(...parts);
}
onMounted(async () => {
  box.value.showModal();
  await nextTick();
  input.value?.focus();
});
</script>
<template>
  <dialog
    ref="box"
    aria-labelledby="dialog-title"
    class="modal"
    @cancel.prevent="closeDialog"
    @click="
      (e) => {
        if (e.target === box && e.offsetX >= 0 && e.offsetY >= 0) {
          const r = box.getBoundingClientRect();
          if (
            e.clientX < r.left ||
            e.clientX > r.right ||
            e.clientY < r.top ||
            e.clientY > r.bottom
          )
            closeDialog();
        }
      }
    "
  >
    <button class="modal-x icon-btn" aria-label="Закрыть" @click="closeDialog">
      <Icon name="X" />
    </button>
    <ImportFiles v-if="kind === 'import'" :c="c" />
    <template v-else
      ><div v-if="kind !== 'search'" class="modal-emblem">
        <Icon
          :name="
            kind === 'newset'
              ? 'Layers3'
              : kind === 'detection'
                ? 'ScanFace'
                : kind.startsWith('trash') || kind === 'purge'
                  ? 'Trash2'
                  : 'Folder'
          "
        />
      </div>
      <h2 id="dialog-title">{{ titles[kind] }}</h2>
      <template v-if="kind === 'search'"
        ><label class="search-input search-box"
          ><Icon name="Search" /><input
            ref="input"
            v-model="q"
            placeholder="Название коллекции, набора или раздела"
            @keydown.enter="results[0] && follow(results[0].url)"
        /></label>
        <div class="search-results">
          <button
            v-for="r in results"
            class="search-result"
            @click="follow(r.url)"
          >
            <Picture v-if="r.src" :src="r.src" alt="" /><span
              v-else
              class="search-symbol"
              ><Icon :name="r.icon" /></span
            ><span
              >{{ r.name }}<small>{{ r.sub }}</small></span
            ><Icon name="ChevronRight" :size="15" />
          </button>
          <p v-if="!results.length" class="muted">Ничего не найдено.</p>
        </div></template
      >
      <template v-else-if="kind === 'manage'"
        ><div class="menu-actions">
          <button @click="openDialog('rename', { c })">
            <Icon name="Pencil" />Изменить название и описание</button
          ><button
            @click="
              c.favorite = !c.favorite;
              save();
              closeDialog();
            "
          >
            <Icon name="Star" />{{
              c.favorite ? "Убрать из избранного" : "Добавить в избранное"
            }}</button
          ><button
            @click="
              c.archived = !c.archived;
              save();
              closeDialog();
              toast(
                c.archived ? 'Коллекция в архиве' : 'Коллекция восстановлена',
              );
            "
          >
            <Icon name="Archive" />{{
              c.archived ? "Вернуть из архива" : "Переместить в архив"
            }}</button
          ><button
            class="danger-text"
            @click="openDialog('trashcollection', { c })"
          >
            <Icon name="Trash2" />Переместить в корзину
          </button>
        </div></template
      >
      <form v-else @submit.prevent="submit">
        <template v-if="kind === 'collection' || kind === 'rename'"
          ><label class="field"
            >Название коллекции<input
              ref="input"
              v-model="name"
              required
              maxlength="100"
              placeholder="Например, Портреты в студии" /></label
          ><label class="field"
            >Тип изображений<select v-model="type">
              <option v-for="k in kinds">{{ k }}</option>
            </select></label
          ><label class="field"
            >Описание <span class="optional">по желанию</span
            ><textarea
              v-model="desc"
              rows="3"
              placeholder="Что объединяет изображения?"
            ></textarea></label
        ></template>
        <template v-else-if="kind === 'newset'"
          ><label class="field"
            >Название набора<input
              ref="input"
              v-model="name"
              required
              maxlength="100"
              placeholder="Например, Первая выборка" /></label
          ><label class="field"
            >Коллекция<select
              v-model="coll"
              aria-label="Коллекция"
              required
              :disabled="!!c"
              @change="trigger = collection(coll)?.trigger || ''"
            >
              <option v-for="x in active" :value="x.id">{{ x.name }}</option>
            </select></label
          >
          <div class="two-col">
            <label class="field"
              >Цель<select v-model="goal">
                <option>Персонаж</option>
                <option>Стиль</option>
                <option>Одежда</option>
              </select></label
            ><label class="field"
              >Триггер<input v-model="trigger" placeholder="my_subject"
            /></label>
          </div>
          <p class="callout">
            В исходный состав попадут только принятые кадры.
          </p></template
        >
        <template v-else-if="kind === 'detection'"
          ><label class="field"
            >Количество людей<input
              type="number"
              min="0"
              max="99"
              required
              v-model.number="number" /></label
          ><label class="field"
            >Причина исправления<textarea
              ref="input"
              v-model="reason"
              required
              rows="3"
            ></textarea></label
        ></template>
        <p v-else-if="kind === 'trashimages'" class="muted">
          Выбрано изображений: {{ d.ids.length }}. Их можно восстановить в
          корзине.
        </p>
        <p
          v-else-if="kind === 'trashcollection' || kind === 'trashrevision'"
          class="muted"
        >
          «{{ c?.name || d.r?.name }}» можно будет восстановить в корзине.
        </p>
        <p v-else-if="kind === 'purge'" class="callout amber">
          {{
            purgeBlock ||
            "Объект «" +
              d.row.x.name +
              "» будет удалён без возможности восстановления."
          }}
        </p>
        <p v-if="err" role="alert" class="warning-text">{{ err }}</p>
        <div class="modal-foot">
          <button type="button" class="secondary" @click="closeDialog">
            Отмена</button
          ><button
            :class="
              kind === 'purge' || kind.startsWith('trash')
                ? 'danger'
                : 'primary'
            "
            type="submit"
            :disabled="!!purgeBlock"
          >
            {{
              kind === "collection"
                ? "Создать коллекцию"
                : kind === "newset"
                  ? "Создать набор"
                  : kind === "purge"
                    ? "Удалить навсегда"
                    : kind.startsWith("trash")
                      ? "В корзину"
                      : "Сохранить"
            }}
          </button>
        </div>
      </form>
    </template>
  </dialog>
</template>
