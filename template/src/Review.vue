<script setup>
import { ref, computed } from "vue";
import {
  db,
  active,
  collection,
  imagesOf,
  reviewImages,
  reasons,
  save,
  toast,
  openDialog,
} from "./store";
const scope = ref(""),
  reason = ref(""),
  picked = ref(""),
  last = ref(null);
const candidates = computed(() =>
  reviewImages.value.filter(
    (i) =>
      (!scope.value || i.collection === scope.value) &&
      (!reason.value || i.reason === reason.value),
  ),
);
const item = computed(
  () =>
    candidates.value.find((i) => i.id === picked.value) || candidates.value[0],
);
const refImage = computed(
  () =>
    item.value &&
    (imagesOf(item.value.collection).find(
      (i) => i.id !== item.value.id && i.reference,
    ) ||
      imagesOf(item.value.collection).find(
        (i) => i.id !== item.value.id && i.status === "accepted",
      )),
);
function decide(state) {
  const i = item.value;
  if (state === "accepted" && i.qaPending) {
    toast("Сначала подтвердите результат проверки фона в редакторе");
    return;
  }
  last.value = { id: i.id, status: i.status };
  i.status = state;
  save();
  toast(state === "accepted" ? "Кадр принят" : "Кадр исключён");
}
function undo() {
  const i = db.images.find((i) => i.id === last.value.id);
  i.status = last.value.status;
  picked.value = i.id;
  last.value = null;
  save();
}
</script>
<template>
  <div class="page-heading">
    <div>
      <h1>Очередь проверки</h1>
      <p>Сравните спорные кадры и примите решение по каждому.</p>
    </div>
    <button v-if="last" class="secondary" @click="undo">
      <Icon name="Undo2" />Отменить решение
    </button>
  </div>
  <div class="toolbar">
    <select v-model="scope" aria-label="Коллекция">
      <option value="">Все коллекции</option>
      <option v-for="c in active" :value="c.id">{{ c.name }}</option></select
    ><select v-model="reason" aria-label="Причина проверки">
      <option value="">Все причины</option>
      <option v-for="r in reasons">{{ r }}</option></select
    ><span class="muted">{{ candidates.length }} в очереди</span>
  </div>
  <div v-if="item" class="review-layout">
    <section class="panel review-panel">
      <div class="panel-head">
        <span class="pill review">{{ item.reason }}</span
        ><a :href="'#/editor/' + item.id" class="text-btn"
          ><Icon name="Pencil" :size="15" />В редактор</a
        >
      </div>
      <div class="review-main">
        <Picture :src="item.url" :alt="item.name" />
      </div>
      <div class="panel-body">
        <h2>{{ item.name }}</h2>
        <p class="muted">{{ collection(item.collection).name }}</p>
        <div class="actions">
          <button class="primary" @click="decide('accepted')">
            <Icon name="Check" />Принять кадр</button
          ><button class="secondary" @click="decide('excluded')">
            <Icon name="X" />Исключить</button
          ><button class="text-btn" @click="openDialog('detection', { item })">
            Исправить детекцию
          </button>
        </div>
      </div>
    </section>
    <aside class="stack">
      <div class="panel panel-body">
        <h3>Кадр для сравнения</h3>
        <template v-if="refImage"
          ><Picture
            class="reference"
            :src="refImage.url"
            :alt="refImage.name"
          /><span class="muted">{{ refImage.name }}</span></template
        >
        <p v-else class="muted">В коллекции ещё нет принятого кадра.</p>
      </div>
      <div class="panel panel-body">
        <h3>Требуют решения</h3>
        <button
          v-for="i in candidates"
          class="search-result"
          :class="{ chosen: item.id === i.id }"
          @click="picked = i.id"
        >
          <Picture :src="i.url" alt="" /><span
            >{{ i.name }}<small>{{ i.reason }}</small></span
          >
        </button>
      </div>
    </aside>
  </div>
  <div v-else class="empty">
    <Icon name="CircleCheck" :size="35" />
    <h3>Очередь пуста</h3>
    <p>Все кадры по выбранным фильтрам разобраны.</p>
  </div>
</template>
