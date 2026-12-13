<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeading from '../../../shared/ui/PageHeading.vue';
import { readPersonCount, type PersonCountFrame } from '../api/personCount';
import FramePreview from '../components/FramePreview.vue';
import PersonReview from '../components/PersonReview.vue';

const props = defineProps<{ collection: string; asset: string }>();
const route = useRoute();
const frame = ref<PersonCountFrame>();
const error = ref('');
const saved = ref(false);
const fromDraft = computed(
  () => typeof route.query.draft === 'string' && typeof route.query.item === 'string',
);
const back = computed(() => ({
  name: fromDraft.value ? 'drafts' : 'gallery',
  params: { collection: props.collection },
  query: route.query,
}));
async function load(afterSave = false) {
  error.value = '';
  try {
    frame.value = await readPersonCount(props.asset);
    saved.value = afterSave;
  } catch {
    error.value = 'Не удалось загрузить результат проверки.';
  }
}
onMounted(() => load());
</script>
<template>
  <section>
    <PageHeading
      title="Проверка числа персонажей"
      :description="frame?.name"
    >
      <RouterLink
        class="secondary"
        :to="back"
        ><ArrowLeft :size="16" />{{ fromDraft ? 'К набору' : 'В галерею' }}</RouterLink
      >
    </PageHeading>
    <div
      v-if="frame"
      class="person-workspace"
    >
      <div class="panel person-preview">
        <FramePreview
          :asset="asset"
          :name="frame.name"
          :loading="false"
        />
      </div>
      <section class="panel panel-body">
        <h2>Сколько персонажей в кадре?</h2>
        <p>Посмотрите на изображение, укажите точное число и кратко поясните свой ответ.</p>
        <PersonReview
          :id="asset"
          :version="frame.version"
          :decision="frame.person"
          :boxes="[]"
          :thumbnail="null"
          expanded
          @changed="load(true)"
          @conflict="load()"
        />
        <p
          v-if="saved"
          role="status"
        >
          {{
            !frame.person.corrected
              ? 'Ручное исправление отменено.'
              : frame.person.count === 1
                ? 'Сохранено. В кадре один персонаж.'
                : 'Сохранено. Для включения в набор в кадре должен быть один персонаж.'
          }}
        </p>
      </section>
    </div>
    <div
      v-if="error"
      role="alert"
    >
      {{ error }}
      <button
        type="button"
        class="secondary"
        @click="load()"
      >
        Повторить загрузку
      </button>
    </div>
    <p
      v-else-if="!frame"
      role="status"
    >
      Загружаем кадр…
    </p>
  </section>
</template>
<style scoped>
.person-workspace {
  display: grid;
  gap: 16px;
  grid-template-columns: minmax(0, 3fr) minmax(265px, 2fr);
  align-items: start;
}
.person-preview {
  overflow: hidden;
}
.person-workspace h2 {
  margin-top: 0;
}
@media (max-width: 720px) {
  .person-workspace {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
