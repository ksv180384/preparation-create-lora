<script setup lang="ts">
import PageHeading from '../../../shared/ui/PageHeading.vue';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import { PackageOpen } from 'lucide-vue-next';
import { onMounted, onUnmounted, ref } from 'vue';
import { apiData, errorText } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';
import { archiveFolder, downloadUrl } from '../api/publication';
import RevisionZipButton from '../components/RevisionZipButton.vue';
import AiToolkitGuideLink from '../components/AiToolkitGuideLink.vue';
const props = defineProps<{ collection: string }>();
type Entry = {
  id: string;
  format: string;
  status: string;
  bytes: number | null;
  relative_path: string;
  revision_id: string;
  draft_id: string;
  number: number;
  revision_removed_at: string | null;
  error_message: string | null;
};
const rows = ref<Entry[]>([]),
  error = ref('');
let timer: ReturnType<typeof setTimeout>;
let closed = false;
const loading = ref(true);
async function load() {
  clearTimeout(timer);
  try {
    await openSession();
    rows.value = await apiData<Entry[]>('collections/' + props.collection + '/exports');
    error.value = '';
  } catch (e) {
    error.value = errorText(e);
  } finally {
    loading.value = false;
    if (!closed && (error.value || rows.value.some((x) => x.status === 'pending'))) {
      timer = setTimeout(load, 1500);
    }
  }
}
onMounted(load);
onUnmounted(() => {
  closed = true;
  clearTimeout(timer);
});
</script>
<template>
  <section>
    <PageHeading
      title="Экспорты коллекции"
      description="Готовые папки и ZIP-архивы опубликованных версий набора."
    />
    <AiToolkitGuideLink />
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <article
      v-for="e in rows"
      :key="e.id"
      class="panel panel-body"
    >
      <RouterLink
        v-if="!e.revision_removed_at"
        :to="{
          name: 'drafts',
          params: { collection },
          query: { draft: e.draft_id },
          hash: '#revision-' + e.revision_id,
        }"
        >Версия {{ e.number }}</RouterLink
      >
      <span v-else>Версия {{ e.number }} · публикация удалена</span>
      <h3>{{ e.format === 'zip' ? 'ZIP' : 'Папка датасета' }}</h3>
      <div>
        {{ e.status === 'ready' ? 'Готово' : e.status === 'pending' ? 'Сборка' : 'Ошибка' }}
        {{ e.error_message }}
      </div>
      <p v-if="e.status === 'ready'">exports/{{ e.relative_path }} · {{ e.bytes }} байт</p>
      <RevisionZipButton
        v-if="e.status === 'ready' && e.format === 'folder'"
        :prepare="() => archiveFolder(e.id)"
        @finished="load"
      />
      <a
        v-if="e.status === 'ready' && e.format === 'zip'"
        class="primary"
        :href="downloadUrl(e.id)"
        >Скачать ZIP</a
      >
    </article>
    <p
      v-if="loading"
      role="status"
    >
      Загрузка экспортов…
    </p>
    <EmptyState
      v-else-if="!rows.length && !error"
      :icon="PackageOpen"
      title="Пока нет экспортов"
      description="Откройте набор и нажмите «Скачать ZIP» на опубликованной версии."
      ><RouterLink
        class="secondary"
        :to="{ name: 'drafts', params: { collection } }"
        >К наборам</RouterLink
      ></EmptyState
    >
  </section>
</template>
