<script setup lang="ts">
import GalleryCard from '../components/GalleryCard.vue';
import { useOutpaintRefresh } from '../components/useOutpaintRefresh';
import DeleteImageDialog from '../components/DeleteImageDialog.vue';
import GalleryToolbar from '../components/GalleryToolbar.vue';
import GalleryLightbox from '../components/GalleryLightbox.vue';
import GalleryDropZone from '../components/GalleryDropZone.vue';
import { ended, useJobFeed } from '../../jobs/stores/jobFeed';
import { useGalleryImport } from '../api/useGalleryImport';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import AppTooltip from '../../../shared/ui/AppTooltip.vue';
import { computed, nextTick, onMounted, onUnmounted, ref, useId, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  Image as ImageIcon,
  ImagePlus,
  Images,
  ChartColumn,
  ScanSearch,
  Replace,
  Trash2,
} from 'lucide-vue-next';
import { openSession } from '../../../shared/api/session';
import { listImages, type Asset, type Filters } from '../api/images';
import { apiData } from '../../../shared/api/apiData';
import { rememberQuery, savedScrollTop, scrollKey } from '../api/galleryLocation';
import CollectionAnalysis from '../components/CollectionAnalysis.vue';
import QualityDashboard from '../components/QualityDashboard.vue';
import BulkCaptions from '../components/BulkCaptions.vue';
import DraftSelection from '../components/DraftSelection.vue';
import DraftComposer from '../components/DraftComposer.vue';
import GallerySelectAll from '../components/GallerySelectAll.vue';

const showFrames = ref(localStorage.getItem('gallery-show-frames') !== 'off');
watch(showFrames, (value) => localStorage.setItem('gallery-show-frames', value ? 'on' : 'off'));
const notice = ref('');
const props = defineProps<{ collection: string }>();
const sections = [
  { id: 'gallery', label: 'Галерея', icon: Images },
  { id: 'quality', label: 'Качество коллекции', icon: ChartColumn },
  { id: 'analysis', label: 'Анализ кадров', icon: ScanSearch },
  { id: 'captions', label: 'Замена в подписях', icon: Replace },
] as const;
const route = useRoute(),
  router = useRouter();
const section = computed<(typeof sections)[number]['id']>({
  get: () => {
    if (
      ['#analysis-tags', '#analysis-checks', '#analysis-pairs', '#analysis-sets'].includes(
        route.hash,
      )
    ) {
      return 'analysis';
    }
    return (
      sections.find(
        (tab) =>
          '#' + tab.id === route.hash && (tab.id !== 'captions' || route.query.state !== 'trash'),
      )?.id ?? 'gallery'
    );
  },
  set: (tab) => {
    void router.replace({ query: route.query, hash: tab === 'gallery' ? '' : '#' + tab });
  },
});
function selectedForCollection() {
  return JSON.parse(
    sessionStorage.getItem('selected-images:' + props.collection) ?? '[]',
  ) as string[];
}
const selected = ref(selectedForCollection());
const tileWidth = ref(Number(sessionStorage.getItem('gallery-tile:' + props.collection)) || 195);
watch(
  () => props.collection,
  () => {
    selected.value = selectedForCollection();
    tileWidth.value = Number(sessionStorage.getItem('gallery-tile:' + props.collection)) || 195;
  },
);
watch(
  selected,
  (ids) => sessionStorage.setItem('selected-images:' + props.collection, JSON.stringify(ids)),
  { flush: 'sync' },
);
watch(tileWidth, (width) =>
  sessionStorage.setItem('gallery-tile:' + props.collection, String(width)),
);
const filters = computed<Filters>(() => ({
  state: String(route.query.state ?? 'active'),
  q: String(route.query.q ?? ''),
  sort: String(route.query.sort ?? 'newest'),
  processing: String(route.query.processing ?? ''),
  caption: String(route.query.caption ?? ''),
}));
function clearFilters() {
  void router.replace({
    query: { ...route.query, processing: undefined, caption: undefined },
  });
}
const items = ref<Asset[]>([]),
  cursor = ref<string | null>(null),
  total = ref(0),
  name = ref(''),
  error = ref(''),
  busy = ref(false);
const view = useTemplateRef('view'),
  width = ref(800),
  height = ref(500),
  scroll = ref(0);
const columns = computed(() => {
  const preferredWidth = width.value <= 600 ? tileWidth.value * 0.85 : tileWidth.value;
  return Math.max(1, Math.floor(width.value / preferredWidth));
});
const rowHeight = computed(
  () => Math.floor((width.value - 8 - (columns.value - 1) * 8) / columns.value) + 8,
);
const start = computed(
  () => Math.max(0, Math.floor(scroll.value / rowHeight.value) - 2) * columns.value,
);
const end = computed(
  () => start.value + (Math.ceil(height.value / rowHeight.value) + 5) * columns.value,
);
const rows = computed(() => items.value.slice(start.value, end.value));
const countRows = computed(() => Math.ceil(items.value.length / columns.value));
let restoring = true;
let scrollHost: HTMLElement | null = null;
let restoreGeneration = 0;
let generation = 0,
  resize: ResizeObserver | undefined;
let pagesLoaded = 0;
async function load(more = false) {
  if (more && (busy.value || !cursor.value)) {
    return;
  }
  const seq = ++generation;
  busy.value = true;
  error.value = '';
  try {
    await openSession();
    const refreshed: Asset[] = more ? [...items.value] : [];
    let next = more ? cursor.value : null;
    const target = more ? 1 : Math.max(1, pagesLoaded);
    let loaded = 0;
    do {
      const page = await listImages(props.collection, filters.value, next ?? undefined);
      if (seq !== generation) {
        return;
      }
      refreshed.push(...page.data);
      next = page.meta.next_cursor;
      total.value = page.meta.total;
      name.value = page.meta.name;
      loaded++;
    } while (next && loaded < target);
    items.value = refreshed;
    cursor.value = next;
    pagesLoaded = more ? pagesLoaded + loaded : loaded;
  } catch (e) {
    if (seq === generation) {
      error.value = e instanceof Error ? e.message : 'Ошибка галереи.';
    }
  } finally {
    if (seq === generation) {
      busy.value = false;
    }
  }
}
const feed = useJobFeed();
useOutpaintRefresh(
  () =>
    items.value.some((asset) =>
      asset.draft_preparation.some((d) => d.remaining.includes('generating_background')),
    ),
  () => {
    if (!busy.value && !restoring) {
      void load();
    }
  },
);
let refreshTimer: ReturnType<typeof setTimeout>;
function scheduleRefresh() {
  clearTimeout(refreshTimer);
  refreshTimer = setTimeout(() => {
    if (busy.value || restoring) {
      scheduleRefresh();
    } else {
      void load();
    }
  }, 350);
}
watch(
  () =>
    feed.jobs.filter(
      (job) =>
        job.collection_id === props.collection &&
        ('thumbnail' in job.stages || 'normalize' in job.stages) &&
        ended(job.status),
    ).length,
  () => {
    if (
      filters.value.state !== 'trash' &&
      (filters.value.processing ||
        items.value.some((asset) => ['queued', 'processing'].includes(asset.processing)))
    ) {
      scheduleRefresh();
    }
  },
);
const input = useTemplateRef('fileInput');
watch(
  () =>
    feed.jobs
      .filter(
        (job) =>
          job.collection_id === props.collection &&
          ended(job.status) &&
          [
            'transform',
            'comfy_generate',
            'comfy_recover',
            'lm_caption',
            'cv_people',
            'cv_yoloe',
          ].some((stage) => stage in job.stages),
      )
      .map((job) => job.id)
      .sort()
      .join(','),
  () => {
    if (
      (items.value.length || filters.value.caption === 'needs_review') &&
      filters.value.state !== 'trash'
    ) {
      scheduleRefresh();
    }
  },
);
const lightbox = useTemplateRef('lightbox');
const draftTools = useTemplateRef('draftTools');
const {
  add,
  repeat,
  busy: uploading,
  status: uploadStatus,
  errors: uploadErrors,
  retryable,
  previews,
} = useGalleryImport(props.collection, scheduleRefresh);
watch(items, (assets) => {
  for (const asset of assets) {
    if (asset.thumbnail_id) {
      previews.delete(asset.id);
    }
  }
});
function frameClosed(
  id: string,
  saved: { frame_crop?: Asset['frame_crop']; frame_crop_version: number },
) {
  const item = items.value.find((row) => row.id === id);
  if (item && saved.frame_crop_version >= item.frame_crop_version) {
    Object.assign(item, saved);
  }
  scheduleRefresh();
}
function chooseFiles(event: Event) {
  section.value = 'gallery';
  const target = event.currentTarget as HTMLInputElement;
  add(target.files);
  target.value = '';
}
function openDraftTools() {
  void draftTools.value?.open();
}
async function addToDraft(asset: string) {
  if (!selected.value.includes(asset)) {
    selected.value = [...selected.value, asset];
  }
  await nextTick();
  openDraftTools();
}
function chooseRecommended(ids: string[]) {
  selected.value = ids;
  section.value = 'gallery';
  void nextTick(openDraftTools);
}
function savedPosition() {
  const offset =
    scrollHost && view.value
      ? view.value.getBoundingClientRect().top -
        scrollHost.getBoundingClientRect().top +
        scrollHost.scrollTop
      : 0;
  return savedScrollTop(props.collection, filters.value, offset);
}
async function restorePosition() {
  const request = ++restoreGeneration;
  restoring = true;
  const target = section.value === 'gallery' ? savedPosition() : 0;
  do {
    await load(items.value.length > 0);
    await nextTick();
    if (request !== restoreGeneration) {
      return;
    }
  } while (
    target > 0 &&
    view.value &&
    cursor.value &&
    !error.value &&
    !busy.value &&
    scrollHost &&
    scrollHost.scrollHeight - scrollHost.clientHeight < target
  );
  if (scrollHost && section.value === 'gallery') {
    scrollHost.scrollTop = target;
  }
  restoring = false;
  measureViewport();
}
const deleteDialog = useTemplateRef('deleteDialog');
const deleteTrigger = useTemplateRef('deleteTrigger');
const deleteHint = useId();
async function restore(asset: Asset) {
  try {
    await apiData('images/' + asset.id + '/restore', 'POST', { expected_version: asset.version });
    notice.value = 'Изображение восстановлено.';
    await load();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось восстановить изображение.';
  }
}
function deselect(ids: string[]) {
  const excluded = new Set(ids);
  selected.value = selected.value.filter((id) => !excluded.has(id));
}
function removed(ids: string[], pending: number) {
  deselect(ids);
  const removedIds = new Set(ids);
  const remaining = items.value.filter((asset) => !removedIds.has(asset.id));
  total.value -= items.value.length - remaining.length;
  items.value = remaining;
  for (const id of ids) {
    previews.delete(id);
  }
  notice.value = pending
    ? `Удалено сразу — ${ids.length - pending}. Ожидают фоновой очистки — ${pending}.`
    : `Удалено кадров — ${ids.length}.`;
  void load();
}
function update(key: keyof Filters, value: string) {
  void router.replace({ query: { ...route.query, [key]: value || undefined } });
}
function measureViewport() {
  const grid = view.value;
  if (!grid || !scrollHost || section.value !== 'gallery' || !grid.clientWidth) {
    return;
  }
  width.value = grid.clientWidth;
  height.value = scrollHost.clientHeight;
  scroll.value = Math.max(
    0,
    scrollHost.getBoundingClientRect().top - grid.getBoundingClientRect().top,
  );
  if (!restoring && !error.value && end.value >= items.value.length) {
    void load(true);
  }
}
function onScroll() {
  if (!restoring && scrollHost && section.value === 'gallery') {
    sessionStorage.setItem(
      scrollKey(props.collection, filters.value),
      String(scrollHost.scrollTop),
    );
  }
  measureViewport();
}
watch(
  section,
  (tab) => {
    if (scrollHost) {
      scrollHost.scrollTop = tab === 'gallery' ? savedPosition() : 0;
      measureViewport();
    }
  },
  { flush: 'post' },
);
watch(
  () => scrollKey(props.collection, filters.value),
  () => {
    scroll.value = 0;
    restoring = true;
    if (scrollHost) {
      scrollHost.scrollTop = 0;
    }
    clearTimeout(refreshTimer);
    pagesLoaded = 0;
    total.value = 0;
    items.value = [];
    cursor.value = null;
    rememberQuery(props.collection, route.query);
    void restorePosition();
  },
);
onMounted(async () => {
  window.addEventListener('focus', scheduleRefresh);
  await nextTick();
  scrollHost = view.value?.closest<HTMLElement>('.main-scroll') ?? null;
  if (view.value && scrollHost) {
    scrollHost.addEventListener('scroll', onScroll, { passive: true });
    resize = new ResizeObserver(measureViewport);
    resize.observe(scrollHost);
    resize.observe(view.value);
    const page = view.value.closest('.page-body');
    if (page) {
      resize.observe(page);
    }
    measureViewport();
  }
  rememberQuery(props.collection, route.query);
  await restorePosition();
});
onUnmounted(() => {
  window.removeEventListener('focus', scheduleRefresh);
  restoreGeneration++;
  generation++;
  clearTimeout(refreshTimer);
  resize?.disconnect();
  scrollHost?.removeEventListener('scroll', onScroll);
});
</script>
<template>
  <section>
    <header class="gallery-heading">
      <div class="gallery-title">
        <h1>{{ name || 'Исходники' }}</h1>
        <span
          v-if="section === 'gallery'"
          class="image-count"
          title="Количество изображений"
          >{{ total.toLocaleString('ru-RU') }} фото</span
        >
      </div>
      <div
        v-if="filters.state !== 'trash'"
        class="gallery-add"
      >
        <small>Можно перетащить в галерею</small>
        <button
          type="button"
          class="primary"
          @click="input?.click()"
        >
          <ImagePlus :size="17" />Добавить изображение
        </button>
        <input
          ref="fileInput"
          type="file"
          accept=".jpeg,.jpg,.png,.webp"
          multiple
          hidden
          @change="chooseFiles"
        />
      </div>
    </header>
    <nav
      class="collection-sections"
      aria-label="Разделы коллекции"
    >
      <button
        v-for="tab in sections.filter((tab) => tab.id !== 'captions' || filters.state !== 'trash')"
        :key="tab.id"
        type="button"
        :aria-current="section === tab.id ? 'page' : undefined"
        @click="section = tab.id"
      >
        <component
          :is="tab.icon"
          :size="17"
          aria-hidden="true"
        />{{ tab.label }}
      </button>
    </nav>
    <div v-show="section === 'gallery'">
      <GalleryToolbar
        v-model:tile-width="tileWidth"
        v-model:show-frames="showFrames"
        :filters="filters"
        :busy="busy"
        @update="update"
        @refresh="load()"
        @clear-filters="clearFilters"
      >
        <GallerySelectAll
          v-if="filters.state !== 'trash'"
          v-model="selected"
          :collection="collection"
          :filters="filters"
          :items="items"
          :more="!!cursor"
        />
        <DraftComposer
          v-if="filters.state !== 'trash' && selected.length"
          ref="draftTools"
          :key="collection"
          :collection="collection"
          :collection-name="name"
          :ids="selected"
          @clear="selected = []"
        />
        <template v-if="filters.state !== 'trash' && selected.length">
          <button
            ref="deleteTrigger"
            class="secondary delete-selection"
            type="button"
            aria-label="Удалить выбранные"
            aria-haspopup="dialog"
            :aria-describedby="deleteHint"
            @click="deleteDialog?.openSelected(collection, selected)"
          >
            <Trash2
              :size="15"
              aria-hidden="true"
            />
          </button>
          <AppTooltip
            :id="deleteHint"
            :anchor="deleteTrigger"
            title="Удалить выбранные"
            :description="`Выбрано кадров — ${selected.length}. Перед безвозвратным удалением можно проверить список. В него входят и отмеченные кадры, скрытые фильтрами.`"
          />
        </template>
      </GalleryToolbar>
      <DraftSelection
        v-if="filters.state !== 'trash'"
        :collection="collection"
      />
      <p
        v-if="notice"
        role="status"
        class="gallery-message"
      >
        {{ notice }}
      </p>
      <p
        v-if="uploadStatus"
        role="status"
        class="gallery-message"
      >
        {{ uploadStatus }}
      </p>
      <div
        v-if="uploadErrors.length"
        role="alert"
        class="upload-errors"
      >
        <ul>
          <li
            v-for="(message, index) in uploadErrors"
            :key="index"
          >
            {{ message }}
          </li>
        </ul>
        <button
          v-if="retryable"
          type="button"
          class="secondary"
          :disabled="uploading"
          @click="repeat"
        >
          Повторить загрузку
        </button>
      </div>
      <p
        v-if="error"
        role="alert"
      >
        {{ error }}
      </p>
      <GalleryDropZone
        :enabled="filters.state !== 'trash'"
        @files="add"
        ><div
          ref="view"
          class="gallery-viewport"
          role="region"
          :class="{ populated: items.length }"
          aria-label="Галерея исходников"
        >
          <div
            v-if="items.length"
            :style="{ height: countRows * rowHeight + 'px', position: 'relative' }"
          >
            <div
              class="virtual-grid"
              :style="{
                gridTemplateColumns: 'repeat(' + columns + ',minmax(0,1fr))',
                gridAutoRows: rowHeight - 8 + 'px',
                top: Math.floor(start / columns) * rowHeight + 'px',
              }"
            >
              <GalleryCard
                v-for="asset in rows"
                :key="asset.id"
                v-model="selected"
                :asset="asset"
                :collection="collection"
                :show-frames="showFrames"
                :review-caption="filters.caption === 'needs_review'"
                :preview-file="previews.get(asset.id)"
                :trash="filters.state === 'trash'"
                :to="{
                  name: 'viewer',
                  params: { collection, asset: asset.id },
                  query: route.query,
                }"
                @remove="deleteDialog?.open(asset)"
                @restore="restore(asset)"
                @edit="lightbox?.open(asset)"
                @add-to-draft="addToDraft(asset.id)"
              />
            </div>
          </div>
          <p
            v-if="busy && !items.length"
            role="status"
          >
            Загрузка изображений…
          </p>
          <EmptyState
            v-else-if="!error && !total"
            :icon="ImageIcon"
            :title="
              filters.state === 'trash'
                ? 'В корзине нет подходящих кадров'
                : filters.caption === 'needs_review'
                  ? 'Нет кадров для сверки описания по этим фильтрам'
                  : 'Здесь пока нет изображений'
            "
            :description="
              filters.q || filters.processing || filters.caption
                ? 'Попробуйте изменить поиск или фильтры.'
                : filters.state === 'trash'
                  ? 'Здесь появятся кадры, отправленные в корзину.'
                  : 'Перетащите JPEG, PNG или WebP сюда или нажмите «Добавить изображение».'
            "
          />
        </div>
      </GalleryDropZone>
      <DeleteImageDialog
        ref="deleteDialog"
        @removed="removed"
        @unavailable="deselect"
        @refresh="load()"
      />
      <GalleryLightbox
        ref="lightbox"
        @closed="frameClosed"
        :collection="collection"
      />
      <button
        v-if="cursor"
        class="secondary"
        :disabled="busy"
        @click="load(true)"
      >
        Показать ещё
      </button>
    </div>
    <KeepAlive :key="collection">
      <QualityDashboard
        v-if="section === 'quality'"
        :collection="collection"
      />
      <CollectionAnalysis
        v-else-if="section === 'analysis'"
        :collection="collection"
        :selected="selected"
        @select="chooseRecommended"
      />
      <BulkCaptions
        v-else-if="section === 'captions' && filters.state !== 'trash'"
        :collection="collection"
        :selected="selected"
        :filters="filters"
        :total="total"
        @gallery="section = 'gallery'"
        @changed="load()"
      />
    </KeepAlive>
  </section>
</template>
<style scoped>
.delete-selection {
  width: 34px;
  height: 34px;
  min-height: 34px;
  padding: 0;
  justify-content: center;
  color: #a52f40;
}
.gallery-viewport {
  overflow-anchor: none;
}
.virtual-grid {
  display: grid;
  position: absolute;
  left: 0;
  right: 0;
  gap: 8px;
  padding: 4px;
}
.gallery-heading,
.gallery-title,
.gallery-add {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.gallery-heading {
  justify-content: space-between;
  margin-bottom: 10px;
}
.gallery-title {
  min-width: 0;
}
.gallery-title h1 {
  margin: 0;
  overflow-wrap: anywhere;
  line-height: 1.15;
  font-size: clamp(1.35rem, 2.1vw, 1.9rem);
}
.image-count,
.gallery-add small {
  font-size: 0.82rem;
  color: var(--muted);
}
.image-count {
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}
.gallery-add .primary {
  min-height: 36px;
}
.gallery-message,
.upload-errors {
  padding: 5px 4px;
  margin: 0 0 5px;
}
.upload-errors {
  color: #853942;
}
.upload-errors ul {
  max-height: 120px;
  overflow: auto;
  margin: 0;
}
@media (max-width: 850px) {
  .gallery-add small {
    display: none;
  }
}
@media (max-width: 640px) {
  .gallery-heading {
    align-items: start;
    gap: 8px;
  }
  .gallery-add .primary {
    font-size: 0.83rem;
    padding-inline: 9px;
  }
}
.collection-sections {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  padding: 4px;
  margin: 0 0 14px;
  border: 1px solid var(--line);
  background: white;
  border-radius: 12px;
}
.collection-sections button {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  padding: 8px 13px;
  border-radius: 8px;
  color: var(--muted);
  font-size: 0.87rem;
  font-weight: 600;
}
.collection-sections button:hover {
  background: #f6f3f8;
}
.collection-sections button[aria-current] {
  background: var(--pale);
  color: #5d3981;
}
@media (max-width: 600px) {
  .collection-sections {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .collection-sections button {
    justify-content: flex-start;
    padding-inline: 7px;
    font-size: 0.8rem;
  }
}
.gallery-viewport:not(.populated) {
  border: 1px dashed #d3cadc;
  background: #fcfbfd;
  border-radius: 12px;
}
.gallery-viewport > p {
  padding: 15px;
}
</style>
