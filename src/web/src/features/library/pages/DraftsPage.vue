<script setup lang="ts">
import PageHeading from '../../../shared/ui/PageHeading.vue';
import { useOutpaintRefresh } from '../components/useOutpaintRefresh';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import {
  ArrowLeft,
  ArrowRight,
  Layers3,
  FolderPlus,
  LayoutGrid,
  Captions,
  PackageCheck,
  FolderOpen,
  Tag,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { apiFetch } from '../../../shared/api/apiFetch';
import { openSession } from '../../../shared/api/session';
import { savedQuery } from '../api/galleryLocation';
import { profiles, loadProfiles, universalProfile } from '../api/preparationProfiles';
import AiToolkitGuideLink from '../components/AiToolkitGuideLink.vue';
import { frameStatus, type DraftFrame, type DraftDetail, type DraftListEntry } from '../api/drafts';
import CaptionSelection from '../components/CaptionSelection.vue';
import DraftTriggerField from '../components/DraftTriggerField.vue';
import DraftPublication from '../components/DraftPublication.vue';
import DraftFrameEditor, { type FrameEditorTool } from '../components/DraftFrameEditor.vue';
import DraftFrameDialog from '../components/DraftFrameDialog.vue';
import DraftPicker from '../components/DraftPicker.vue';
import DraftComposer from '../components/DraftComposer.vue';
import DraftFrameRow from '../components/DraftFrameRow.vue';
const dirty = ref(false);
const triggerDirty = ref(false);
const triggerField = useTemplateRef('triggerField');
const props = defineProps<{ collection: string }>();
const route = useRoute(),
  router = useRouter();
const editing = ref(typeof route.query.item === 'string' ? route.query.item : '');
const editorTool = ref<FrameEditorTool>('caption');
const editor = useTemplateRef('editor');
const search = ref('');
const detailTitle = ref<HTMLHeadingElement>();
const preparedComposer = ref<InstanceType<typeof DraftComposer>>();
watch(
  [() => route.query.assemble, preparedComposer],
  ([intent, form]) => {
    if (intent === 'prepared' && form) {
      void form.open();
    }
  },
  { flush: 'post' },
);
const draftId = computed(() => (typeof route.query.draft === 'string' ? route.query.draft : ''));
const list = ref<DraftListEntry[]>([]),
  draft = ref<DraftDetail | null>(null),
  error = ref(''),
  busy = ref(false);
const loading = ref(true);
useOutpaintRefresh(
  () => !!draft.value?.items.some((item) => item.remaining.includes('generating_background')),
  () => {
    if (!loading.value && !busy.value && !dirty.value) {
      void load();
    }
  },
);
const sections = [
  { id: 'frames', label: 'Состав набора', icon: LayoutGrid },
  { id: 'captions', label: 'Описания', icon: Captions },
  { id: 'publication', label: 'Публикация и экспорт', icon: PackageCheck },
] as const;
const section = ref<(typeof sections)[number]['id']>('frames');
async function editTrigger() {
  section.value = 'captions';
  await nextTick();
  triggerField.value?.focus();
}
function triggerSaved(saved: { id: string; trigger: string | null; version: number }) {
  if (draft.value?.id === saved.id && draft.value.version <= saved.version) {
    Object.assign(draft.value, saved);
  }
}
const filters = [
  { id: 'all', label: 'Все кадры' },
  { id: 'notIncluded', label: 'Не включены' },
  { id: 'pending', label: 'Требуют внимания' },
  { id: 'ready', label: 'Готовые' },
] as const;
type FrameFilter = (typeof filters)[number]['id'];
const filter = ref<FrameFilter>('all');
const frameGroups = computed(() => {
  const all = draft.value?.items ?? [];
  const groups: Record<FrameFilter, DraftFrame[]> = {
    all,
    notIncluded: [],
    pending: [],
    ready: [],
  };
  for (const frame of all) {
    groups[frameStatus(frame)].push(frame);
    if (!frame.included) {
      groups.notIncluded.push(frame);
    }
  }
  return groups;
});
const visibleFrames = computed(() => frameGroups.value[filter.value]);
const includedCount = computed(
  () => frameGroups.value.all.length - frameGroups.value.notIncluded.length,
);
const editorFrames = computed(() => {
  const frames = visibleFrames.value;
  if (!editing.value || frames.some((frame) => frame.id === editing.value)) {
    return frames;
  }
  // Keep the open frame in the pager if a saved edit changes its status.
  const matching = new Set(frames);
  return frameGroups.value.all.filter((frame) => frame.id === editing.value || matching.has(frame));
});
const profileName = computed(() => {
  const id = draft.value?.profile_id || universalProfile;
  return profiles.value.find((p) => p.id === id)?.family ?? id;
});
const editorIndex = computed(() =>
  editorFrames.value.findIndex((frame) => frame.id === editing.value),
);
const editedFrame = computed(() => editorFrames.value[editorIndex.value]);
const cover = computed(() => list.value.find((d) => d.id === draftId.value)?.cover_thumbnail_id);
const readyIncluded = computed(() => frameGroups.value.ready.filter((i) => i.included).length);
const needsPreparation = computed(() => includedCount.value > readyIncluded.value);
let generation = 0;
async function load() {
  const seq = ++generation;
  loading.value = true;
  error.value = '';
  try {
    await openSession();
    const res = await apiFetch(`/api/collections/${props.collection}/drafts`);
    if (!res.ok) {
      throw new Error('Не удалось загрузить наборы.');
    }
    const rows = (await res.json()).data as DraftListEntry[];
    if (seq !== generation) {
      return;
    }
    list.value = rows;
    const id = draftId.value;
    if (!rows.some((d) => d.id === id)) {
      draft.value = null;
      return;
    }
    if (draft.value?.id !== id) {
      draft.value = null;
      triggerDirty.value = false;
      section.value = 'frames';
      filter.value = 'all';
      editing.value = '';
    }
    const detail = await apiFetch(`/api/drafts/${id}`);
    if (!detail.ok) {
      throw new Error('Набор недоступен.');
    }
    const value = (await detail.json()).data;
    if (seq === generation) {
      draft.value = value;
    }
  } catch (e) {
    if (seq === generation) {
      error.value = e instanceof Error ? e.message : 'Ошибка загрузки.';
    }
  } finally {
    if (seq === generation) {
      loading.value = false;
    }
  }
}
async function toggle(item: DraftFrame, key: 'included' | 'pinned', e: Event) {
  const box = e.target as HTMLInputElement;
  const checked = box.checked;
  box.checked = item[key];
  if (!draft.value) {
    return;
  }
  busy.value = true;
  try {
    const res = await apiFetch(`/api/drafts/${draft.value.id}/items/${item.id}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ [key]: checked, expected_version: item.version }),
    });
    if (!res.ok) {
      const body = await res.json();
      await load();
      throw new Error(body.error.field_errors?.included?.[0] ?? body.error.message_ru);
    }
    await load();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Ошибка изменения.';
  } finally {
    busy.value = false;
  }
}
async function focusRequestedItem() {
  if (route.hash.startsWith('#revision-')) {
    section.value = 'publication';
    return;
  }
  const item = route.query.item;
  if (!item && draft.value?.id === draftId.value) {
    detailTitle.value?.focus({ preventScroll: true });
    detailTitle.value?.scrollIntoView({ block: 'nearest' });
    return;
  }
  if (
    typeof item !== 'string' ||
    !draft.value?.items.some((row) => row.id === item) ||
    draft.value.id !== route.query.draft
  ) {
    return;
  }
  section.value = 'frames';
  if (!visibleFrames.value.some((frame) => frame.id === item)) {
    filter.value = 'all';
  }
  const step = route.hash.slice(1);
  editing.value = ['file', 'include'].includes(step) ? '' : item;
  if (editing.value) {
    editorTool.value =
      step === 'geometry' ||
      step === 'background' ||
      step === 'generate' ||
      (step === 'trainer' && [universalProfile, 'flux2-klein-4b'].includes(draft.value.profile_id))
        ? step
        : 'caption';
    return;
  }
  await nextTick();
  const row = document.getElementById('draft-frame-' + item);
  const target = Array.from(row?.querySelectorAll<HTMLElement>('[data-preparation]') ?? []).find(
    (el) => el.dataset.preparation === step,
  );
  (target ?? row)?.scrollIntoView({ block: 'center' });
  (target?.querySelector<HTMLElement>('summary, textarea:enabled, input:enabled') ?? target)?.focus(
    { preventScroll: true },
  );
}
async function openFrame(id: string) {
  await router.push({ query: { draft: draftId.value, item: id } });
  await focusRequestedItem();
}
async function closeEditor(id: string) {
  editing.value = '';
  if (route.query.item) {
    await router.replace({ query: { ...route.query, item: undefined }, hash: '' });
  }
  await nextTick();
  const trigger = document.getElementById('draft-frame-' + id)?.querySelector<HTMLElement>('.edit');
  (
    trigger ?? document.querySelector<HTMLElement>('.status-filters [aria-pressed="true"]')
  )?.focus();
}
function moveFrame(direction: -1 | 1) {
  const target = editorFrames.value[editorIndex.value + direction];
  if (!target || !editedFrame.value) {
    return;
  }
  editing.value = target.id;
  if (route.query.item) {
    void router.replace({
      query: { ...route.query, item: target.id },
      hash: '#' + editorTool.value,
    });
  }
}
function refreshOpenDraft() {
  if (
    draft.value &&
    !document.hidden &&
    !loading.value &&
    !busy.value &&
    !dirty.value &&
    !triggerDirty.value
  ) {
    void load();
  }
}
onMounted(() => {
  window.addEventListener('focus', refreshOpenDraft);
  document.addEventListener('visibilitychange', refreshOpenDraft);
  void load();
  void loadProfiles().catch(() => {});
});
onUnmounted(() => {
  window.removeEventListener('focus', refreshOpenDraft);
  document.removeEventListener('visibilitychange', refreshOpenDraft);
});
watch(
  () => props.collection,
  () => {
    search.value = '';
  },
);
watch([draftId, () => props.collection], load);
watch(
  draftId,
  (id, previous) => {
    if (!id && previous) {
      document.getElementById('set-card-' + previous)?.focus();
    }
  },
  { flush: 'post' },
);
watch(
  [() => route.query.item, () => route.hash, () => draft.value?.id],
  (next, previous) => {
    if (previous[0] && !next[0] && next[2] === previous[2]) {
      editing.value = '';
      return;
    }
    void focusRequestedItem();
  },
  {
    flush: 'post',
  },
);
</script>
<template>
  <section class="drafts-screen">
    <PageHeading
      v-if="!draftId"
      title="Наборы коллекции"
      description="Объедините подготовленные кадры с описаниями в набор для обучения или выберите исходники в галерее."
    >
      <DraftComposer
        v-if="list.some((d) => d.items_count === 1)"
        :key="collection"
        ref="preparedComposer"
        :collection="collection"
        prepared-only
      />
      <RouterLink
        class="secondary"
        :to="{
          name: 'gallery',
          params: { collection },
          query: { ...savedQuery(collection), state: 'active' },
        }"
        ><FolderPlus
          :size="16"
          aria-hidden="true"
        />Выбрать кадры в галерее</RouterLink
      >
    </PageHeading>
    <button
      v-else
      type="button"
      class="back-to-sets"
      :disabled="dirty || busy || triggerDirty"
      @click="router.push({ name: 'drafts', params: { collection } })"
    >
      <ArrowLeft :size="16" />Все наборы коллекции
    </button>
    <p
      v-if="error"
      role="alert"
      class="notice"
    >
      {{ error }}
      <button
        class="secondary"
        @click="load"
      >
        Обновить
      </button>
    </p>
    <div
      class="draft-layout"
      v-if="list.length || draftId"
    >
      <DraftPicker
        v-if="!draftId"
        v-model="search"
        :drafts="list"
        :collection="collection"
      />
      <section
        v-else-if="draft && draft.id === draftId"
        class="draft-content panel"
        aria-label="Выбранный набор"
      >
        <header class="draft-header">
          <div class="set-title">
            <span class="folder"
              ><img
                v-if="cover"
                :src="'/api/media/' + cover"
                alt="" /><FolderOpen
                v-else
                :size="22"
                aria-hidden="true"
            /></span>
            <div>
              <h1
                ref="detailTitle"
                tabindex="-1"
              >
                {{ draft.name }}
              </h1>
              <p>Профиль · {{ profileName }}</p>
              <button
                type="button"
                class="trigger-link"
                :disabled="dirty"
                @click="editTrigger"
              >
                <Tag
                  :size="14"
                  aria-hidden="true"
                />{{ draft.trigger ? 'Триггер · ' + draft.trigger : 'Задать триггерное слово' }}
              </button>
            </div>
          </div>
          <div class="included-count">
            <strong>Включено {{ includedCount }} из {{ frameGroups.all.length }}</strong>
            <span v-if="includedCount"
              >Подготовлено к публикации · {{ readyIncluded }} из {{ includedCount }}</span
            >
            <span v-else>Отметьте кадры для экспорта в составе набора</span>
            <progress
              v-if="includedCount"
              :max="includedCount"
              :value="readyIncluded"
              aria-label="Подготовлено включённых кадров"
            />
          </div>
        </header>
        <nav
          class="set-sections"
          aria-label="Разделы набора"
        >
          <button
            v-for="tab in sections"
            :key="tab.id"
            type="button"
            :aria-current="section === tab.id ? 'page' : undefined"
            :disabled="(dirty || triggerDirty) && section !== tab.id"
            @click="section = tab.id"
          >
            <component
              :is="tab.icon"
              :size="16"
              aria-hidden="true"
            />{{ tab.label }}
          </button>
        </nav>
        <div
          v-show="section === 'frames'"
          class="workspace"
        >
          <div class="section-heading">
            <h3>Кадры</h3>
            <button
              v-if="includedCount && !needsPreparation"
              type="button"
              class="secondary"
              :disabled="dirty"
              @click="section = 'publication'"
            >
              Перейти к публикации<ArrowRight :size="15" />
            </button>
          </div>
          <p class="frame-help">
            «Все кадры» показывает весь состав. Галочка «Включить в набор» определяет, какие кадры
            попадут в экспорт.
          </p>
          <div
            class="status-filters"
            role="group"
            aria-label="Состояние кадров"
          >
            <button
              v-for="f in filters"
              :key="f.id"
              type="button"
              :aria-pressed="filter === f.id"
              :disabled="dirty"
              @click="filter = f.id"
            >
              {{ f.label }} <span>{{ frameGroups[f.id].length }}</span>
            </button>
          </div>
          <p
            v-if="filter !== 'all'"
            class="filter-summary"
            role="status"
          >
            Показано {{ visibleFrames.length }} из {{ frameGroups.all.length }}
          </p>
          <div
            v-if="visibleFrames.length"
            class="frame-list"
          >
            <DraftFrameRow
              v-for="item in visibleFrames"
              :key="item.id"
              :frame="item"
              :draft="draft.id"
              :name="draft.name"
              :profile="draft.profile_id"
              :collection="collection"
              :block="
                item.technical_block
                  ? (item.block_message ?? 'Не удалось включить кадр в набор.')
                  : undefined
              "
              :editing="editing === item.id"
              :dirty="dirty"
              :busy="busy"
              @toggle="(key, event) => toggle(item, key, event)"
              @edit="
                editorTool = 'caption';
                editing = item.id;
              "
              @revisit="focusRequestedItem"
            />
          </div>
          <p
            v-else
            class="empty-frames"
          >
            {{
              !frameGroups.all.length
                ? 'В этом наборе пока нет кадров.'
                : filter === 'notIncluded'
                  ? 'Все кадры включены в набор.'
                  : 'Кадров с таким статусом нет.'
            }}
          </p>
          <DraftFrameDialog
            v-if="editedFrame"
            :name="editedFrame.name"
            :index="editorIndex"
            :total="editorFrames.length"
            :busy="editor?.busy ?? false"
            @close="editor?.requestClose()"
            @move="editor?.requestLeave($event)"
          >
            <DraftFrameEditor
              ref="editor"
              :key="editedFrame.id"
              v-model:tool="editorTool"
              :profile="draft.profile_id"
              :sizing="
                draft.settings_snapshot?.trainer_profile ??
                draft.settings_snapshot?.preparation_profile
              "
              :collection="collection"
              :draft="draft.id"
              :item="editedFrame"
              @dirty="dirty = $event"
              @refresh="load"
              @move="moveFrame"
              @close="closeEditor(editedFrame.id)"
            />
          </DraftFrameDialog>
        </div>
        <div
          v-show="section === 'captions'"
          class="workspace"
        >
          <DraftTriggerField
            ref="triggerField"
            :key="draft.id"
            :draft="draft.id"
            :trigger="draft.trigger"
            :version="draft.version"
            :disabled="dirty || busy || loading"
            :reload="load"
            @saved="triggerSaved"
            @dirty="triggerDirty = $event"
          />
          <CaptionSelection
            :key="draft.id + '-captions'"
            :draft="draft.id"
            :version="draft.version"
            :items="draft.items"
            :dirty="dirty || triggerDirty"
          />
        </div>
        <div
          v-show="section === 'publication'"
          class="workspace"
        >
          <AiToolkitGuideLink :profile="draft.profile_id" />
          <DraftPublication
            :key="draft.id"
            :draft="draft.id"
            :version="draft.version"
            :dirty="dirty || triggerDirty"
            :active="section === 'publication'"
            :collection="collection"
            :items="draft.items"
            @fork="router.replace({ query: { draft: $event } })"
            @edit-frame="openFrame"
            @frames="section = 'frames'"
          />
        </div>
      </section>
      <p
        v-else-if="loading"
        role="status"
      >
        Загрузка набора…
      </p>
      <p
        v-else-if="!error"
        class="empty-frames"
      >
        Этот набор недоступен. Вернитесь к списку и выберите другой.
      </p>
    </div>
    <p
      v-else-if="loading"
      role="status"
    >
      Загрузка наборов…
    </p>
    <EmptyState
      v-else-if="!error"
      :icon="Layers3"
      title="Пока нет наборов"
      description="Откройте галерею, отметьте нужные кадры и нажмите «Создать набор»."
    />
  </section>
</template>
<style scoped>
.back-to-sets {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin-bottom: 12px;
  color: var(--accent);
  min-height: 32px;
  font-weight: 600;
}
.draft-content {
  min-width: 0;
  container: draft-content / inline-size;
}
.draft-header,
.set-title,
.set-sections,
.status-filters,
.section-heading {
  display: flex;
  align-items: center;
}
.draft-header {
  padding: clamp(14px, 2.2vw, 24px);
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  background: linear-gradient(110deg, #f5eff9, #fcfaff 68%, white);
  border-radius: 12px 12px 0 0;
}
.set-title {
  gap: 12px;
  min-width: 0;
  flex: 1;
}
.set-title h1 {
  margin: 0;
  font-size: clamp(1.22rem, 2.4vw, 1.8rem);
  overflow-wrap: anywhere;
  line-height: 1.25;
}
.set-title p,
.section-heading span,
.included-count span {
  font-size: 0.82rem;
  color: var(--muted);
}
.set-title p {
  margin: 4px 0 0;
}
.trigger-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  margin-top: 4px;
  padding: 3px 0;
  color: var(--accent);
  font-size: 0.84rem;
  overflow-wrap: anywhere;
  text-align: left;
}
.folder {
  display: grid;
  place-items: center;
  flex: none;
  width: 72px;
  height: 72px;
  color: #664385;
  background: #efe6f6;
  border-radius: 12px;
  overflow: hidden;
}
.folder img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.included-count {
  display: grid;
  gap: 5px;
  text-align: left;
  font-variant-numeric: tabular-nums;
}
.included-count strong {
  font-size: 0.99rem;
}
.included-count progress {
  width: 100%;
  height: 6px;
  border: 0;
  border-radius: 10px;
  overflow: hidden;
  background: #e9e4ed;
}
.included-count progress::-webkit-progress-bar {
  background: #e9e4ed;
}
.included-count progress::-webkit-progress-value {
  background: #56836d;
}
.included-count progress::-moz-progress-bar {
  background: #56836d;
}
.frame-help {
  margin: 6px 0;
  font-size: 0.86rem;
  color: var(--muted);
}
.set-sections {
  border-block: 1px solid var(--line);
  padding: 0 12px;
  gap: 4px;
  flex-wrap: wrap;
  background: #fbfafc;
}
.set-sections button,
.status-filters button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  font-size: 0.84rem;
  color: var(--muted);
}
.set-sections button {
  border-bottom: 2px solid transparent;
  padding: 8px 10px;
  font-weight: 600;
}
.set-sections button[aria-current] {
  border-color: #79549b;
  color: #59347d;
}
.workspace {
  padding: clamp(12px, 2vw, 22px);
}
.section-heading {
  justify-content: space-between;
  gap: 8px;
  flex-wrap: wrap;
}
.section-heading h3 {
  margin: 0;
  font-size: 1.03rem;
}
.status-filters {
  gap: 5px;
  flex-wrap: wrap;
  margin: 12px 0;
}
.status-filters button {
  padding: 3px 9px;
  border-radius: 7px;
  min-height: 30px;
}
.status-filters button[aria-pressed='true'] {
  background: #624283;
  color: white;
  font-weight: 650;
}
.filter-summary {
  margin: 0 0 10px;
  color: var(--muted);
  font-size: 0.85rem;
  font-variant-numeric: tabular-nums;
}
.status-filters span {
  font-variant-numeric: tabular-nums;
}
.frame-list {
  display: grid;
  gap: 9px;
}
.empty-frames,
.notice {
  padding: 15px;
  border-radius: 10px;
  background: #f8f6fa;
  font-size: 0.9rem;
}
.notice {
  color: #893e36;
}
@container draft-content (max-width:440px) {
  .set-sections {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0;
    padding: 0 5px;
  }
  .set-sections button {
    justify-content: center;
    flex-direction: column;
    align-self: stretch;
    gap: 4px;
    line-height: 1.15;
    padding: 7px 5px;
    font-size: 0.77rem;
  }
  .folder {
    width: 54px;
    height: 54px;
  }
  .included-count {
    text-align: left;
  }
  .set-title {
    flex-basis: 100%;
  }
}
</style>
