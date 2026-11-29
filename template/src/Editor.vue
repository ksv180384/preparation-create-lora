<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from "vue";
import { db, imagesOf, collection, go, save, toast } from "./store";
const props = defineProps({ id: String }),
  item = db.images.find((i) => i.id === props.id),
  c = collection(item.collection);
const tab = ref(item.qaPending ? "Фон и QA" : "Подпись"),
  mode = ref(item.qaPending ? "Сравнить" : "Результат"),
  zoom = ref(1),
  pan = ref({ x: 0, y: 0 }),
  stage = ref(null),
  canvas = ref(null),
  tool = ref("Brush"),
  brush = ref(18),
  redo = ref([]),
  live = ref(null),
  drag = ref(null),
  saving = ref("Сохранено");
const layers = ref({
    mask: true,
    protection: true,
    crop: true,
    retained: true,
    added: true,
  }),
  compare = ref(50);
const choices = ["Исходные пропорции", "1:1", "4:5", "16:9"];
item.strokes ||= [];
const siblings = computed(() => imagesOf(c.id)),
  idx = computed(() => siblings.value.findIndex((i) => i.id === item.id));
const width = item.width || (item.id.endsWith("-2") ? 720 : 679),
  height = item.height || (item.id.endsWith("-2") ? 358 : 380);
const previewQA = computed(
  () => item.qa && item.qa.state !== "rejected" && mode.value !== "Оригинал",
);
const showSuggestion = ref(false);
function approveResult() {
  if (
    !item.qa?.pixelMatch ||
    item.strokes.length ||
    item.geometry !== choices[0]
  )
    return;
  item.qa.state = "approved";
  item.qaPending = false;
  item.generated = true;
  item.captionReviewed = false;
  item.status = "review";
  item.reason = "Проверить пригодность";
  persist();
  toast("Фон подтверждён. Проверьте подпись к результату.");
}
const fit = computed(() => {
  if (!item.geometry || item.geometry === choices[0])
    return { width: "100%", height: "100%" };
  const [w, h] = item.geometry.split(":").map(Number),
    ratio = w / h,
    source = width / height;
  return {
    width: Math.min(100, (ratio / source) * 100) + "%",
    height: Math.min(100, (source / ratio) * 100) + "%",
  };
});
let saveTimer;
function persist() {
  saving.value = "Сохраняется…";
  const ok = save();
  clearTimeout(saveTimer);
  saveTimer = setTimeout(
    () => (saving.value = ok ? "Сохранено" : "Ошибка сохранения"),
    250,
  );
}
onBeforeUnmount(() => clearTimeout(saveTimer));
function geometryChanged() {
  item.captionReviewed = false;
  if (item.qa && item.qa.state !== "rejected") {
    item.qa.state = "pending";
    item.qaPending = true;
    item.generated = false;
    item.status = "review";
    item.reason = "Неподтверждённая генерация";
  }
  persist();
}
function move(delta) {
  const id = siblings.value[idx.value + delta]?.id;
  if (id) go("editor", id);
}
function point(e) {
  const r = canvas.value.getBoundingClientRect();
  return [
    Math.round(Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)) * 1000),
    Math.round(Math.min(1, Math.max(0, (e.clientY - r.top) / r.height)) * 1000),
  ];
}
function start(e) {
  if (e.button !== 0) return;
  e.currentTarget.setPointerCapture(e.pointerId);
  if (
    tab.value === "Маска" &&
    tool.value !== "Move" &&
    mode.value !== "Оригинал"
  ) {
    live.value = { tool: tool.value, size: brush.value, points: [point(e)] };
  } else {
    drag.value = { x: e.clientX - pan.value.x, y: e.clientY - pan.value.y };
  }
}
function draw(e) {
  if (live.value) live.value.points.push(point(e));
  else if (drag.value)
    pan.value = { x: e.clientX - drag.value.x, y: e.clientY - drag.value.y };
}
function end() {
  if (live.value) {
    if (live.value.points.length === 1)
      live.value.points.push(live.value.points[0].map((p) => p + 0.1));
    item.strokes.push(live.value);
    live.value = null;
    redo.value = [];
    geometryChanged();
  }
  drag.value = null;
}
function undo() {
  if (item.strokes.length) {
    redo.value.push(item.strokes.pop());
    geometryChanged();
  }
}
function repeat() {
  if (redo.value.length) {
    item.strokes.push(redo.value.pop());
    geometryChanged();
  }
}
const strokes = computed(() => [
  ...item.strokes,
  ...(live.value ? [live.value] : []),
]);
function hotkey(e) {
  if (
    e.target.closest("input,textarea,select,button,[role=dialog]") ||
    document.querySelector("dialog[open]")
  )
    return;
  if (e.key === "ArrowLeft") move(-1);
  if (e.key === "ArrowRight") move(1);
}
window.addEventListener("keydown", hotkey);
onBeforeUnmount(() => window.removeEventListener("keydown", hotkey));
</script>
<template>
  <div class="page-heading">
    <div>
      <a class="back" :href="'#/collection/' + c.id"
        ><Icon name="ChevronLeft" :size="15" />{{ c.name }}</a
      >
      <h1>Редактор кадра</h1>
      <p>{{ item.name }} · {{ width }} × {{ height }} px</p>
    </div>
    <div class="heading-actions">
      <span class="save-state"
        ><Icon name="CheckCheck" :size="16" />{{ saving }}</span
      ><button
        class="icon-btn"
        aria-label="Предыдущий кадр"
        :disabled="idx === 0"
        @click="move(-1)"
      >
        <Icon name="ChevronLeft" /></button
      ><span>{{ idx + 1 }} / {{ siblings.length }}</span
      ><button
        class="icon-btn"
        aria-label="Следующий кадр"
        :disabled="idx === siblings.length - 1"
        @click="move(1)"
      >
        <Icon name="ChevronRight" />
      </button>
    </div>
  </div>
  <div class="editor-layout">
    <section class="panel workspace">
      <div class="panel-head">
        <div class="segmented text-seg">
          <button
            v-for="t in ['Оригинал', 'Результат', 'Сравнить']"
            :aria-pressed="mode === t"
            @click="mode = t"
          >
            {{ t }}
          </button>
        </div>
      </div>
      <div class="canvas-stage" ref="stage">
        <div
          class="image-plane"
          ref="canvas"
          :style="{
            transform:
              'translate(' + pan.x + 'px,' + pan.y + 'px) scale(' + zoom + ')',
            aspectRatio: (previewQA ? item.qa.width : width) + '/' + height,
          }"
          @pointerdown="start"
          @pointermove="draw"
          @pointerup="end"
          @pointercancel="end"
        >
          <Picture
            :src="previewQA ? item.qa.preview : item.url"
            :alt="item.name"
          />
          <div
            v-if="previewQA && mode === 'Сравнить'"
            class="qa-original"
            :style="{ clipPath: 'inset(0 ' + (100 - compare) + '% 0 0)' }"
          >
            <Picture :src="item.url" alt="Сохранённый исходник" />
          </div>
          <div
            v-if="mode !== 'Оригинал'"
            class="overlays"
            :style="{
              clipPath:
                mode === 'Сравнить'
                  ? 'inset(0 0 0 ' + compare + '%)'
                  : undefined,
            }"
          >
            <template v-if="previewQA"
              ><div v-if="layers.added" class="qa-new left"></div>
              <div v-if="layers.added" class="qa-new right"></div>
              <div v-if="layers.retained" class="qa-retained"></div
            ></template>
            <svg
              v-if="layers.mask || layers.protection"
              class="mask-layer"
              viewBox="0 0 1000 1000"
              preserveAspectRatio="none"
            >
              <defs>
                <mask id="silhouette">
                  <rect width="1000" height="1000" fill="black" />
                  <polyline
                    v-for="(s, k) in strokes"
                    :key="k"
                    :points="s.points.map((p) => p.join(',')).join(' ')"
                    fill="none"
                    :stroke="s.tool === 'Eraser' ? 'black' : 'white'"
                    :stroke-width="s.size"
                    vector-effect="non-scaling-stroke"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  />
                </mask>
                <filter
                  id="margin"
                  x="-25%"
                  y="-25%"
                  width="150%"
                  height="150%"
                >
                  <feMorphology
                    operator="dilate"
                    :radius="((item.margin || 8) * 1000) / width"
                  />
                </filter>
              </defs>
              <g v-if="layers.protection" filter="url(#margin)">
                <rect
                  width="1000"
                  height="1000"
                  fill="#fbbf24"
                  opacity=".48"
                  mask="url(#silhouette)"
                />
              </g>
              <rect
                v-if="layers.mask"
                width="1000"
                height="1000"
                fill="#9675ff"
                opacity=".7"
                mask="url(#silhouette)"
              />
            </svg>
            <div
              v-if="layers.crop && item.geometry !== choices[0]"
              class="crop-outline"
              :style="fit"
            ></div>
          </div>
          <div
            v-if="mode === 'Сравнить'"
            class="split-line"
            :style="{ left: compare + '%' }"
          ></div>
        </div>
      </div>
      <div class="panel-head wrap">
        <div class="actions">
          <button
            class="icon-btn"
            :disabled="zoom <= 0.5"
            aria-label="Уменьшить"
            @click="zoom = Math.max(0.5, zoom - 0.25)"
          >
            <Icon name="ZoomOut" /></button
          ><b>{{ Math.round(zoom * 100) }}%</b
          ><button
            class="icon-btn"
            aria-label="Увеличить"
            :disabled="zoom >= 3"
            @click="zoom = Math.min(3, zoom + 0.25)"
          >
            <Icon name="ZoomIn" /></button
          ><button
            class="icon-btn"
            aria-label="Сбросить масштаб и положение"
            @click="
              zoom = 1;
              pan = { x: 0, y: 0 };
            "
          >
            <Icon name="Minimize" />
          </button>
        </div>
        <label v-if="mode === 'Сравнить'" class="inline-label"
          >Граница<input v-model="compare" type="range" min="0" max="100"
        /></label>
      </div>
    </section>
    <aside class="panel panel-body editor-controls">
      <div class="control-tabs">
        <button
          v-for="t in ['Подпись', 'Геометрия', 'Маска', 'Фон и QA']"
          :class="{ selected: tab === t }"
          @click="tab = t"
        >
          {{ t }}
        </button>
      </div>
      <template v-if="tab === 'Подпись'"
        ><h3>Подпись к кадру</h3>
        <label class="field"
          >Текст для TXT<textarea
            v-model="item.caption"
            rows="6"
            @input="
              item.locked = true;
              item.captionReviewed = false;
              persist();
            "
            placeholder="Опишите видимый кадр на английском"
          ></textarea></label
        ><label class="check-label"
          ><input
            v-model="item.locked"
            type="checkbox"
            @change="persist"
          />Защита от замены моделью</label
        >
        <div v-if="!item.captionReviewed" class="callout amber">
          Подтвердите подпись для текущего кадра.
        </div>
        <button
          class="secondary"
          :disabled="!item.caption?.trim()"
          @click="
            item.captionReviewed = true;
            persist();
            toast('Подпись подтверждена');
          "
        >
          <Icon name="FileCheck2" />Подтвердить подпись</button
        ><label class="check-label"
          ><input
            v-model="item.reference"
            type="checkbox"
            @change="persist"
          />Эталон коллекции</label
        >
        <div v-if="item.suggestion" class="suggestion">
          <button class="text-btn" @click="showSuggestion = !showSuggestion">
            <Icon name="GitCompareArrows" :size="15" />Сравнить предложение
          </button>
          <div v-if="showSuggestion">
            <small class="muted">Демонстрационное предложение подписи</small>
            <p lang="en">{{ item.suggestion }}</p>
            <button
              class="secondary"
              @click="
                item.caption = item.suggestion;
                item.locked = true;
                item.captionReviewed = true;
                persist();
                showSuggestion = false;
              "
            >
              Применить предложение
            </button>
          </div>
        </div>
        <a href="#/settings" class="text-btn">Настройки LM Studio</a></template
      >
      <template v-else-if="tab === 'Геометрия'"
        ><h3>Как увидит тренер</h3>
        <label class="field"
          >Пропорции предпросмотра<select
            v-model="item.geometry"
            @change="geometryChanged"
          >
            <option v-for="r in choices">{{ r }}</option>
          </select></label
        ><label class="check-label"
          ><input type="checkbox" v-model="layers.crop" />Рамка
          кадрирования</label
        >
        <div class="callout">
          Универсальный экспорт сохраняет исходную геометрию. Кадрирование можно
          оценить в предпросмотре.
        </div></template
      >
      <template v-else-if="tab === 'Маска'"
        ><h3>Защита силуэта</h3>
        <div class="actions">
          <button
            v-for="t in [
              ['Brush', 'Кисть'],
              ['Eraser', 'Ластик'],
              ['Move', 'Панорама'],
            ]"
            class="icon-btn"
            :class="{ chosen: tool === t[0] }"
            :aria-label="t[1]"
            :title="t[1]"
            @click="
              tool = t[0];
              mode = 'Результат';
            "
          >
            <Icon :name="t[0]" /></button
          ><button
            class="icon-btn"
            aria-label="Отменить штрих"
            :disabled="!item.strokes.length"
            @click="undo"
          >
            <Icon name="Undo2" /></button
          ><button
            class="icon-btn"
            aria-label="Повторить штрих"
            :disabled="!redo.length"
            @click="repeat"
          >
            <Icon name="Redo2" />
          </button>
        </div>
        <label class="field"
          >Кисть · {{ brush }} px<input
            v-model.number="brush"
            type="range"
            min="3"
            max="70" /></label
        ><label class="field"
          >Защитный отступ, px<input
            type="number"
            :value="item.margin ?? 8"
            min="0"
            max="80"
            @change="
              item.margin = Math.max(0, Math.min(80, +$event.target.value));
              geometryChanged();
            " /></label
        ><label class="check-label"
          ><input v-model="layers.mask" type="checkbox" />Слой силуэта</label
        ><label class="check-label"
          ><input v-model="layers.protection" type="checkbox" />Защитный
          отступ</label
        ></template
      >
      <template v-else-if="item.qa"
        ><h3>Проверка расширения фона</h3>
        <p class="muted">Пример результата для ручного сравнения.</p>
        <div class="fact">
          <span>Новые области</span><b>Слева и справа · 20%</b>
        </div>
        <div class="fact">
          <span>Сохранённые пиксели</span><b class="good-text">Совпадают</b>
        </div>
        <label class="check-label"
          ><input type="checkbox" v-model="layers.retained" />Граница исходной
          области</label
        ><label class="check-label"
          ><input type="checkbox" v-model="layers.added" />Новые области
          фона</label
        >
        <p class="callout" :class="{ amber: item.qaPending }">
          {{
            item.qaPending
              ? "Проверьте края кадра, новые фигуры и артефакты."
              : item.qa.state === "approved"
                ? "Результат одобрен вручную."
                : "Результат отклонён."
          }}
        </p>
        <div v-if="item.qaPending" class="actions">
          <button
            class="primary"
            :disabled="item.strokes.length > 0 || item.geometry !== choices[0]"
            @click="approveResult"
          >
            Одобрить фон</button
          ><button
            class="secondary"
            @click="
              item.qa.state = 'rejected';
              item.qaPending = false;
              item.generated = false;
              item.captionReviewed = false;
              item.reason = 'Проверить пригодность';
              persist();
            "
          >
            Отклонить
          </button>
        </div>
        <button
          v-else
          class="text-btn"
          @click="
            item.qa.state = 'pending';
            item.qaPending = true;
            item.generated = false;
            item.status = 'review';
            item.reason = 'Неподтверждённая генерация';
            mode = 'Сравнить';
            persist();
          "
        >
          Пересмотреть решение
        </button></template
      >
      <template v-else
        ><h3>Расширение фона</h3>
        <div class="callout amber">
          Для запуска и сравнения результата нужен подключённый ComfyUI.
        </div>
        <label class="field"
          >Направление предпросмотра<select
            v-model="item.direction"
            @change="persist"
          >
            <option value="">Выберите направление</option>
            <option>Слева</option>
            <option>Справа</option>
            <option>Сверху</option>
            <option>Снизу</option>
          </select></label
        >
        <div class="fact"><span>Сохранённая область</span><b>100%</b></div>
        <div class="fact"><span>Новые пиксели</span><b>0%</b></div>
        <p class="muted">Результата генерации для проверки пока нет.</p>
        <a class="secondary" href="#/settings">Настроить ComfyUI</a></template
      >
    </aside>
  </div>
</template>
