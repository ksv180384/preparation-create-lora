<script setup lang="ts">
import { nextTick, useId, useTemplateRef } from 'vue';
import { BookOpen, FolderPlus, Plus } from 'lucide-vue-next';
import PageHeading from '../../../shared/ui/PageHeading.vue';
import alpine from '../../../../../../template/assets/covers/alpine.webp';

const props = defineProps<{ saving: boolean; error: string }>();
const name = defineModel<string>({ required: true });
const emit = defineEmits<{ create: []; open: [] }>();
const dialog = useTemplateRef('dialog');
const nameInput = useTemplateRef('nameInput');
const title = useId();

function open() {
  emit('open');
  dialog.value?.showModal();
  void nextTick(() => nameInput.value?.focus());
}
function close() {
  dialog.value?.close();
}
function create() {
  if (name.value.trim() && !props.saving) {
    emit('create');
  }
}
defineExpose({ open, close });
</script>
<template>
  <div class="library-hero">
    <img
      class="hero-photo"
      :src="alpine"
      alt=""
    />
    <div class="hero-content">
      <PageHeading title="Библиотека коллекций" />
      <div class="hero-actions">
        <button
          type="button"
          class="hero-create"
          aria-haspopup="dialog"
          @click="open"
        >
          <Plus
            :size="18"
            aria-hidden="true"
          />Создать коллекцию
        </button>
        <RouterLink
          class="help-link"
          :to="{ name: 'help' }"
        >
          <BookOpen
            :size="17"
            aria-hidden="true"
          />Как собрать датасет
        </RouterLink>
      </div>
    </div>
  </div>
  <dialog
    ref="dialog"
    class="create-dialog"
    :aria-labelledby="title"
    @cancel="saving && $event.preventDefault()"
  >
    <form @submit.prevent="create">
      <h2 :id="title">
        <FolderPlus
          :size="21"
          aria-hidden="true"
        />Новая коллекция
      </h2>
      <label
        >Название коллекции
        <input
          ref="nameInput"
          v-model="name"
          required
          maxlength="255"
          :disabled="saving"
          placeholder="Например, портреты в студии"
        />
      </label>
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
          :disabled="saving"
          @click="close"
        >
          Отмена
        </button>
        <button
          type="submit"
          class="primary"
          :disabled="saving || !name.trim()"
        >
          {{ saving ? 'Создаём…' : 'Создать коллекцию' }}
        </button>
      </footer>
    </form>
  </dialog>
</template>
<style scoped>
.library-hero {
  isolation: isolate;
  position: relative;
  display: grid;
  align-items: end;
  min-height: clamp(186px, 17vw, 240px);
  overflow: hidden;
  border-radius: 20px;
  background: #222135;
  color: #fff;
}
.hero-photo,
.library-hero::after {
  position: absolute;
  z-index: -1;
  inset: 0;
  width: 100%;
  height: 100%;
}
.hero-photo {
  object-fit: cover;
  object-position: 50% 28%;
}
.library-hero::after {
  content: '';
  background:
    linear-gradient(90deg, #211d32f5, #24203bd9 35%, #27213945 72%, transparent),
    linear-gradient(0deg, #17172854, transparent 70%);
}
.hero-content {
  padding: clamp(22px, 3.2vw, 46px);
}
.hero-content :deep(.screen-heading) {
  margin-bottom: 23px;
}
.hero-content :deep(h1) {
  max-width: 20ch;
  font-size: clamp(2.15rem, 3.15vw, 3.4rem);
  line-height: 1.06;
  letter-spacing: -0.045em;
  color: white;
  text-wrap: balance;
}
.hero-actions,
.hero-create,
.help-link,
.create-dialog h2,
.create-dialog footer {
  display: flex;
  align-items: center;
}
.hero-actions {
  flex-wrap: wrap;
  gap: 8px 20px;
}
.hero-create,
.help-link {
  min-height: 42px;
  gap: 8px;
  font-size: 0.9rem;
  font-weight: 650;
}
.hero-create {
  padding: 0 15px;
  border-radius: 9px;
  background: #faf6ff;
  color: #422e5e;
}
.hero-create:hover {
  background: #ebdcff;
}
.help-link {
  color: #fff;
  text-underline-offset: 3px;
}
.help-link:hover {
  text-decoration: underline;
}
.hero-actions :focus-visible {
  outline: 3px solid white;
  outline-offset: 3px;
}
.create-dialog {
  width: min(420px, calc(100% - 32px));
  padding: 24px;
  border: 1px solid var(--line);
  border-radius: 16px;
  color: var(--ink);
  box-shadow: 0 18px 60px #20172e38;
}
.create-dialog::backdrop {
  background: #211b2ab0;
}
.create-dialog form {
  display: grid;
  gap: 18px;
}
.create-dialog h2 {
  gap: 10px;
  font-size: 1.25rem;
}
.create-dialog h2 svg {
  color: var(--violet);
}
.create-dialog input {
  width: 100%;
}
.create-dialog footer {
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}
@media (max-width: 520px) {
  .hero-content {
    padding: 22px 18px;
  }
  .hero-content :deep(.screen-heading) {
    margin-bottom: 15px;
  }
  .hero-actions {
    gap: 2px 14px;
  }
  .library-hero::after {
    background: linear-gradient(90deg, #201b31de, #29233875);
  }
}
</style>
