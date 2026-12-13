<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { Check, FolderPlus } from 'lucide-vue-next';
import { computed, ref, useId, useTemplateRef, watch } from 'vue';
import { useMaskCropTools } from './maskCropTools';

const props = defineProps<{
  choices: { item: string; name: string }[];
  choice: string;
  fixed: boolean;
  outside: boolean;
  artifact: string | null;
  accepted: boolean;
  review: string | null;
  canAccept: boolean;
  warning: string;
  approveMask: () => Promise<boolean | undefined> | undefined;
  apply: (item: string, artifact: string | null) => Promise<string>;
}>();
const emit = defineEmits<{ mask: [] }>();
const { crop } = useMaskCropTools();
const title = useId();
const dialog = useTemplateRef('dialog');
const item = ref('');
const busy = ref(false);
const error = ref('');
const notice = ref('');
const locked = computed(() => props.fixed || props.outside);
const destination = computed(() => props.choices.find((d) => d.item === item.value));
const artifactAtOpen = ref<string | null>(null);
watch([crop, () => props.choice, () => props.artifact], () => {
  notice.value = '';
});
function open() {
  error.value = '';
  item.value = props.choice || (!props.choices.length ? 'new' : '');
  artifactAtOpen.value = props.artifact;
  dialog.value?.showModal();
}
async function submit() {
  if (!item.value || busy.value) {
    return;
  }
  busy.value = true;
  error.value = '';
  try {
    notice.value = await props.apply(item.value, artifactAtOpen.value);
    dialog.value?.close();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось применить кадр.';
  } finally {
    busy.value = false;
  }
}
async function confirmMask() {
  busy.value = true;
  error.value = '';
  try {
    if (!(await props.approveMask())) {
      throw new Error('Не удалось подтвердить маску. Проверьте её во вкладке «Маска».');
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось сохранить маску.';
  } finally {
    busy.value = false;
  }
}
function goToMask() {
  dialog.value?.close();
  emit('mask');
}
</script>
<template>
  <div class="apply-frame">
    <span
      v-if="notice || accepted"
      role="status"
      ><Check
        :size="15"
        aria-hidden="true"
      />{{ notice || 'Принято для набора' }}</span
    >
    <button
      v-if="!accepted"
      class="primary"
      type="button"
      aria-haspopup="dialog"
      @click="open"
    >
      <FolderPlus
        :size="16"
        aria-hidden="true"
      />Применить к набору
    </button>
    <dialog
      ref="dialog"
      :aria-labelledby="title"
      @keydown.esc.stop
      @cancel="busy && $event.preventDefault()"
    >
      <form @submit.prevent="submit">
        <h3 :id="title">Применить к набору</h3>
        <p>
          {{ outside ? 'Дорисованный кадр' : 'Кадр по текущей рамке' }} ·
          {{ crop?.target.join(' × ') }} пикс.
        </p>
        <label v-if="!locked">
          Черновик набора
          <AppSelect
            v-model="item"
            :disabled="busy"
            required
          >
            <option
              disabled
              value=""
            >
              Выберите черновик
            </option>
            <option
              v-for="d in choices"
              :key="d.item"
              :value="d.item"
            >
              {{ d.name }}
            </option>
            <option value="new">Новый черновик с этим кадром</option>
          </AppSelect>
        </label>
        <p
          v-else-if="destination"
          class="target-name"
        >
          Набор «{{ destination.name }}»
        </p>
        <p v-if="!review">Сначала обозначьте силуэт на вкладке «Маска».</p>
        <p v-else-if="review !== 'confirmed'">Для подготовки кадра подтвердите маску персонажа.</p>
        <p v-else-if="outside">
          {{
            !canAccept
              ? 'Принятие недоступно. Проверьте результат в окне дорисовки.'
              : warning || 'Проверьте границы силуэта и дорисованный фон.'
          }}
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
            @click="dialog?.close()"
          >
            Отмена
          </button>
          <button
            v-if="!review"
            type="button"
            class="primary"
            @click="goToMask"
          >
            К маске
          </button>
          <button
            v-else-if="review !== 'confirmed'"
            type="button"
            class="primary"
            :disabled="busy"
            @click="confirmMask"
          >
            Подтвердить маску
          </button>
          <button
            v-else
            type="submit"
            class="primary"
            :disabled="busy || !item || (outside && !canAccept)"
          >
            {{ busy ? 'Применяем…' : 'Применить' }}
          </button>
        </footer>
      </form>
    </dialog>
  </div>
</template>
<style scoped>
.apply-frame {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 7px 12px;
  margin-inline-start: auto;
}
.apply-frame > button,
[role='status'] {
  display: inline-flex;
  align-items: center;
  gap: 7px;
}
[role='status'] {
  color: #347052;
  font-size: 0.84rem;
}
dialog {
  width: min(25rem, calc(100% - 2rem));
  max-height: 85dvh;
  box-sizing: border-box;
  border: 1px solid var(--line);
  border-radius: 14px;
  padding: 20px;
  color: inherit;
  box-shadow: 0 12px 40px #23153433;
}
dialog::backdrop {
  background: #21182c66;
}
form {
  display: grid;
  gap: 12px;
}
h3,
p {
  margin: 0;
}
h3 {
  font-size: 1.1rem;
}
p {
  color: var(--muted);
  font-size: 0.88rem;
}
label {
  display: grid;
  gap: 5px;
  font-size: 0.85rem;
  font-weight: 600;
}
select {
  width: 100%;
  min-width: 0;
}
.target-name {
  color: inherit;
}
[role='alert'] {
  color: #9d402b;
}
footer {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 4px;
}
</style>
