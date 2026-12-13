<script setup lang="ts">
import { computed, onMounted, ref, useId, useTemplateRef, watch } from 'vue';
import { Crop, ChevronDown } from 'lucide-vue-next';
import PixelDimensionField from '../../../shared/ui/PixelDimensionField.vue';
import { ApiResponseError } from '../../../shared/api/apiData';
import { useCollectionCrop } from '../api/collectionCrop';
import { profileTarget, type PixelSize } from './cropFrame';

const props = defineProps<{ collection: string; multiple: number; defaultSide: number }>();
const settings = useCollectionCrop(props.collection);
const id = useId();
const panel = useTemplateRef('panel');
const trigger = useTemplateRef('trigger');
const currentLabel = computed(() => {
  const saved = settings.snapshot.value;
  if (!saved) {
    return error.value ? 'Ошибка загрузки' : 'Загрузка…';
  }
  return saved.crop_resolution
    ? profileTarget(saved.crop_resolution, props.multiple).join(' × ') + ' пикс.'
    : 'Свободный размер';
});
const mode = ref<'free' | 'fixed'>('free');
const width = ref<number | ''>(''),
  height = ref<number | ''>('');
const version = ref(0),
  busy = ref(false),
  error = ref('');
const valid = computed(
  () =>
    mode.value === 'free' ||
    [width.value, height.value].every(
      (n) => typeof n === 'number' && Number.isInteger(n) && n >= 1 && n <= 8192,
    ),
);
const target = computed<PixelSize | null>(() =>
  mode.value === 'fixed'
    ? profileTarget([Number(width.value), Number(height.value)], props.multiple)
    : null,
);
const changed = computed(
  () => JSON.stringify(target.value) !== JSON.stringify(settings.snapshot.value?.crop_resolution),
);

function resetDraft() {
  const saved = settings.snapshot.value;
  if (!saved) {
    return;
  }
  version.value = saved.version;
  mode.value = saved.crop_resolution ? 'fixed' : 'free';
  [width.value, height.value] = profileTarget(
    saved.crop_resolution ?? [props.defaultSide, props.defaultSide],
    props.multiple,
  );
  error.value = '';
}
function close() {
  panel.value?.hidePopover();
  trigger.value?.focus({ preventScroll: true });
}
async function load() {
  error.value = '';
  try {
    await settings.load();
    resetDraft();
  } catch {
    error.value = 'Не удалось загрузить разрешение обрезки.';
  }
}
function align() {
  if (valid.value && target.value) {
    [width.value, height.value] = target.value;
  }
}
async function apply() {
  if (busy.value || !valid.value || !changed.value) {
    return;
  }
  busy.value = true;
  error.value = '';
  try {
    await settings.save(target.value, version.value);
    if (panel.value?.matches(':popover-open')) {
      close();
    }
  } catch (e) {
    if (e instanceof ApiResponseError && e.status === 409) {
      await load();
      error.value ||= 'Коллекция изменилась. Загружены текущие настройки.';
    } else {
      error.value = e instanceof Error ? e.message : 'Не удалось сохранить разрешение обрезки.';
    }
  } finally {
    busy.value = false;
  }
}
watch(() => props.multiple, align);
onMounted(load);
</script>
<template>
  <div
    class="crop-field"
    :style="{ '--crop-anchor': '--crop-resolution-' + id }"
  >
    <label
      :for="id + '-trigger'"
      :id="id + '-label'"
      class="crop-label"
    >
      <Crop
        :size="16"
        aria-hidden="true"
      />Разрешение обрезки
    </label>
    <button
      ref="trigger"
      :id="id + '-trigger'"
      class="crop-trigger"
      type="button"
      :popovertarget="id"
      aria-haspopup="dialog"
      :aria-labelledby="id + '-label ' + id + '-value'"
    >
      <span :id="id + '-value'">{{ currentLabel }}</span
      ><ChevronDown
        :size="15"
        aria-hidden="true"
      />
    </button>
    <section
      ref="panel"
      :id="id"
      class="crop-popover"
      popover="auto"
      role="dialog"
      :aria-labelledby="id + '-title'"
      @beforetoggle="$event.newState === 'open' && resetDraft()"
    >
      <form
        class="crop-settings"
        @submit.prevent="apply"
      >
        <h3 :id="id + '-title'">Разрешение обрезки</h3>
        <template v-if="version">
          <div
            class="modes"
            role="radiogroup"
            aria-label="Режим обрезки"
            :aria-describedby="id + '-help'"
          >
            <label
              ><input
                v-model="mode"
                :name="id + '-mode'"
                value="free"
                type="radio"
                :disabled="busy"
              /><span>Свободный размер</span></label
            >
            <label
              ><input
                v-model="mode"
                :name="id + '-mode'"
                value="fixed"
                type="radio"
                :disabled="busy"
              /><span>Для всей коллекции</span></label
            >
          </div>
          <div
            v-if="mode === 'fixed'"
            class="size-fields"
          >
            <PixelDimensionField
              v-model="width"
              label="Ширина"
              name="Ширина для коллекции"
              :min="1"
              :max="8192"
              :disabled="busy"
              @commit="align"
            />
            <span aria-hidden="true">×</span>
            <PixelDimensionField
              v-model="height"
              label="Высота"
              name="Высота для коллекции"
              :min="1"
              :max="8192"
              :disabled="busy"
              @commit="align"
            />
          </div>
          <p
            :id="id + '-help'"
            class="mode-help"
          >
            {{
              mode === 'free'
                ? 'Размер задаётся отдельно при обрезке каждого кадра.'
                : 'У всех кадров будет одно разрешение. Положение рамки выбирается отдельно.'
            }}
            <template v-if="mode === 'fixed' && multiple > 1">
              Шаг профиля · {{ multiple }} пикс.</template
            >
          </p>
        </template>
        <p
          v-else-if="!error"
          role="status"
        >
          Загружаем настройки…
        </p>
        <p
          v-if="error"
          role="alert"
        >
          {{ error }}
        </p>
        <footer>
          <button
            type="button"
            class="secondary"
            :disabled="busy"
            @click="close"
          >
            Отмена
          </button>
          <button
            v-if="version"
            type="submit"
            class="primary"
            :disabled="busy || !valid || !changed"
          >
            {{ busy ? 'Сохраняем…' : 'Применить' }}
          </button>
          <button
            v-else-if="error"
            type="button"
            class="primary"
            @click="load"
          >
            Повторить
          </button>
        </footer>
      </form>
    </section>
  </div>
</template>
<style scoped>
.crop-field,
.crop-label,
.crop-trigger,
.crop-settings footer {
  display: flex;
  align-items: center;
  gap: 8px;
}
.crop-field {
  min-width: 0;
  border-inline-start: 1px solid var(--line);
  padding-inline-start: 14px;
}
.crop-label {
  white-space: nowrap;
  color: #59446c;
  font-size: 0.84rem;
  font-weight: 600;
}
.crop-trigger {
  anchor-name: var(--crop-anchor);
  justify-content: space-between;
  min-height: 32px;
  min-width: 0;
  padding: 5px 10px;
  border: 1px solid #c9c3d1;
  background: white;
  border-radius: 9px;
  color: var(--ink);
  font-size: 0.84rem;
  font-variant-numeric: tabular-nums;
}
.crop-trigger svg {
  flex: none;
  color: #614b78;
}
.crop-trigger:hover,
.crop-field:has(:popover-open) .crop-trigger {
  border-color: var(--violet);
}
.crop-trigger:focus-visible {
  outline: 2px solid var(--violet);
  outline-offset: 2px;
}
.crop-field:has(:popover-open) .crop-trigger svg {
  transform: rotate(180deg);
}
.crop-popover {
  box-sizing: border-box;
  width: min(21rem, calc(100vw - 20px));
  max-height: calc(100dvh - 20px);
  overflow: auto;
  padding: 16px;
  background: white;
  border: 1px solid var(--line);
  border-radius: 12px;
  box-shadow: 0 8px 26px #30243c26;
  color: var(--ink);
}
@supports (top: anchor(bottom)) {
  .crop-popover {
    position: fixed;
    position-anchor: var(--crop-anchor);
    inset: auto;
    top: anchor(bottom);
    left: clamp(10px, anchor(left), max(10px, calc(100vw - 21rem - 10px)));
    margin: 6px 0 0;
    position-try-fallbacks: flip-block;
  }
}
.crop-settings {
  display: grid;
  gap: 12px;
}
.crop-settings h3 {
  margin: 0;
  font-size: 0.98rem;
}
.modes {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  padding: 3px;
  border-radius: 9px;
  background: #f2eff5;
}
.modes label {
  position: relative;
  min-width: 0;
  cursor: pointer;
}
.modes input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  margin: 0;
  opacity: 0;
  cursor: inherit;
}
.modes span {
  display: grid;
  place-items: center;
  min-height: 32px;
  border-radius: 6px;
  font-size: 0.8rem;
  color: var(--muted);
  text-align: center;
}
.modes input:checked + span {
  background: white;
  color: #5a3783;
  font-weight: 650;
  box-shadow: 0 1px 4px #30203921;
}
.modes input:focus-visible + span {
  outline: 2px solid var(--violet);
}
.size-fields {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: end;
  gap: 8px;
}
.size-fields > span {
  line-height: 34px;
  color: var(--muted);
}
.mode-help {
  margin: 0;
  color: var(--muted);
  font-size: 0.82rem;
}
.crop-settings footer {
  justify-content: flex-end;
  border-top: 1px solid var(--line);
  padding-top: 10px;
}
.crop-settings footer button {
  min-height: 32px;
  font-size: 0.82rem;
}
</style>
