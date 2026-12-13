<script setup lang="ts">
import { computed, nextTick, ref, useId, useTemplateRef } from 'vue';
import { useRouter } from 'vue-router';
import { Check, FolderPlus, Layers3, X } from 'lucide-vue-next';
import AppTooltip from '../../../shared/ui/AppTooltip.vue';
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { apiData, createOnce } from '../../../shared/api/apiData';
import { loadProfiles, profiles, usePreparationProfile } from '../api/preparationProfiles';
import {
  defaultVariant,
  workspaceVariant,
  variantKey,
  workspaceCrop,
  type FrameOptions,
} from '../api/draftFrameOptions';
import DraftFrameChoice from './DraftFrameChoice.vue';
import AiToolkitGuideLink from './AiToolkitGuideLink.vue';
import FrameDraftDestination from './FrameDraftDestination.vue';
import type { FrameDestination } from '../api/drafts';

const props = defineProps<{
  collection: string;
  collectionName?: string;
  ids?: string[];
  preparedOnly?: boolean;
  frame?: { id: string; draft?: string; artifact?: string | null; flush: () => Promise<boolean> };
}>();
const emit = defineEmits<{ clear: []; included: [] }>();
const trigger = useTemplateRef('trigger');
const help = useId();
const dialog = useTemplateRef('dialog');
const frameList = useTemplateRef('frameList');
const nameField = useTemplateRef('nameField');
const title = useId();
const router = useRouter();
const preference = usePreparationProfile(props.collection);
const name = ref('');
const assets = ref<FrameOptions[]>([]);
const choices = ref<Record<string, string | null>>({});
const accepted = ref<Record<string, boolean>>({});
const included = ref<Record<string, boolean>>({});
const chosenProfile = ref('');
const destinations = ref<FrameDestination[]>([]);
const destinationId = ref('');
const destination = computed(() => destinations.value.find((d) => d.id === destinationId.value));
const membership = computed(() => destination.value?.items[0]);
const creating = computed(() => !props.frame || destinationId.value === 'new');
const notice = ref('');
const block = computed(() => props.frame && assets.value[0]?.technical_block);
const heading = computed(() =>
  props.frame ? 'Включить в набор' : props.preparedOnly ? 'Набор из готовых кадров' : 'Новый набор',
);
const targetProfile = computed(() =>
  props.preparedOnly || props.frame ? chosenProfile.value : preference.id.value,
);
const members = computed(() =>
  assets.value.filter((a) => !props.preparedOnly || included.value[a.id]),
);
function chosenVariant(asset: FrameOptions) {
  return asset.variants.find((v) => variantKey(v) === choices.value[asset.id]);
}
const error = ref(''),
  loading = ref(false),
  busy = ref(false),
  updatingFrame = ref(false);
const pending = computed(() => busy.value || updatingFrame.value);
const missingApproval = computed(
  () =>
    !membership.value &&
    members.value.some((a) => chosenVariant(a)?.status === 'candidate' && !accepted.value[a.id]),
);
const prepared = computed(() => members.value.filter((a) => !!chosenVariant(a)).length);
const toCrop = computed(
  () =>
    members.value.filter(
      (a) => !!choices.value[a.id] && choices.value[a.id] === workspaceCrop(a)?.key,
    ).length,
);
const canCreate = computed(
  () =>
    !pending.value &&
    !loading.value &&
    !error.value &&
    !block.value &&
    (creating.value
      ? !!name.value.trim() && !!targetProfile.value
      : !!destination.value && !membership.value?.included) &&
    members.value.length > 0 &&
    members.value.length <= 2000 &&
    !missingApproval.value &&
    (!props.preparedOnly || prepared.value === members.value.length),
);
let request = 0;
async function load() {
  const seq = ++request;
  const path = 'collections/' + props.collection + '/draft-options';
  loading.value = true;
  error.value = '';
  try {
    const [data, drafts] = await Promise.all([
      props.preparedOnly
        ? apiData<FrameOptions[]>(path)
        : apiData<FrameOptions[]>(
            path,
            'POST',
            props.frame
              ? { asset_ids: [props.frame.id], for_inclusion: true }
              : { asset_ids: props.ids },
          ),
      props.frame
        ? apiData<FrameDestination[]>(
            'collections/' + props.collection + '/drafts?asset_id=' + props.frame.id,
          )
        : [],
      loadProfiles(),
    ]);
    if (seq !== request) {
      return;
    }
    if (props.frame) {
      destinations.value = drafts;
      if (destinationId.value !== 'new' && !drafts.some((d) => d.id === destinationId.value)) {
        const pending = drafts.filter((d) => d.items[0]?.included === false);
        const suggested =
          pending.length === 1 ? pending[0] : drafts.length === 1 ? drafts[0] : null;
        destinationId.value = suggested?.id ?? (drafts.length ? '' : 'new');
      }
    }
    const next: Record<string, string | null> = {};
    for (const asset of data) {
      const old = choices.value[asset.id];
      next[asset.id] =
        (!props.preparedOnly && old === null) ||
        (!!old && old === workspaceCrop(asset)?.key) ||
        asset.variants.some(
          (v) => variantKey(v) === old && ['ready', 'candidate', 'stale'].includes(v.status),
        )
          ? old
          : props.frame
            ? workspaceVariant(asset, props.frame.artifact)
            : defaultVariant(asset);
    }
    assets.value = props.preparedOnly
      ? data.sort((a, b) => Number(b.variants.length > 1) - Number(a.variants.length > 1))
      : data;
    included.value = Object.fromEntries(data.map((a) => [a.id, included.value[a.id] ?? true]));
    choices.value = next;
    accepted.value = Object.fromEntries(data.map((asset) => [asset.id, false]));
  } catch (e) {
    if (seq === request) {
      error.value = e instanceof Error ? e.message : 'Не удалось загрузить варианты.';
    }
  } finally {
    if (seq === request) {
      loading.value = false;
    }
  }
}
async function open() {
  if (!dialog.value || dialog.value.open) {
    return;
  }
  if (props.frame) {
    if (busy.value) {
      return;
    }
    busy.value = true;
    try {
      if (!(await props.frame.flush()) || !dialog.value?.isConnected) {
        return;
      }
    } finally {
      busy.value = false;
    }
    choices.value = {};
    destinationId.value = props.frame.draft || destinationId.value;
    chosenProfile.value = preference.id.value;
  }
  name.value ||=
    props.collectionName || (props.preparedOnly ? 'Набор для обучения' : 'Новый набор');
  dialog.value.showModal();
  await nextTick();
  if (!props.frame) {
    nameField.value?.focus();
    nameField.value?.select();
  }
  await load();
}
function removed(asset: FrameOptions, id: string) {
  asset.variants = asset.variants.filter((v) => v.artifact !== id);
  if (choices.value[asset.id] === id) {
    choices.value[asset.id] = defaultVariant(asset);
    accepted.value[asset.id] = false;
  }
}
function revealCard(card: HTMLElement) {
  const list = frameList.value;
  if (!list) {
    return;
  }
  const viewport = list.getBoundingClientRect();
  const bounds = card.getBoundingClientRect();
  if (bounds.top >= viewport.top && bounds.bottom <= viewport.bottom) {
    return;
  }
  list.scrollBy({
    top: bounds.top - viewport.top - list.clientTop - parseFloat(getComputedStyle(list).paddingTop),
    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
  });
}
async function refreshAsset(id: string) {
  const [asset] = await apiData<FrameOptions[]>(
    'collections/' + props.collection + '/draft-options',
    'POST',
    { asset_ids: [id], ...(props.frame ? { for_inclusion: true } : {}) },
  );
  const index = assets.value.findIndex((a) => a.id === id);
  if (!asset || asset.id !== id || index < 0) {
    throw new Error('Не удалось обновить варианты кадра.');
  }
  const choice = choices.value[id];
  if (
    choice &&
    choice !== workspaceCrop(asset)?.key &&
    !asset.variants.some(
      (v) => variantKey(v) === choice && ['ready', 'candidate', 'stale'].includes(v.status),
    )
  ) {
    choices.value[id] = defaultVariant(asset);
    accepted.value[id] = false;
  }
  assets.value[index] = asset;
}
async function create() {
  if (!canCreate.value) {
    return;
  }
  busy.value = true;
  try {
    const frames = members.value
      .map((asset) => {
        const variant = chosenVariant(asset);
        return {
          asset_id: asset.id,
          artifact: variant?.artifact ?? null,
          ...(choices.value[asset.id] && choices.value[asset.id] === workspaceCrop(asset)?.key
            ? { workspace_crop_key: choices.value[asset.id] }
            : {}),
          ...(variant?.source_item_id
            ? {
                source_item_id: variant.source_item_id,
                caption_revision_id: variant.caption_revision_id,
              }
            : {}),
          ...(accepted.value[asset.id] ? { accept_candidate: true } : {}),
        };
      })
      .sort((a, b) => a.asset_id.localeCompare(b.asset_id));
    if (props.frame && destination.value) {
      const draft = destination.value;
      const item = membership.value;
      if (item) {
        await apiData('drafts/' + draft.id + '/items/' + item.id, 'PATCH', {
          expected_version: item.version,
          included: true,
        });
      } else {
        await createOnce('drafts/' + draft.id + '/items', { frame: frames[0] });
      }
      notice.value = 'Кадр включён в набор «' + draft.name + '»';
      dialog.value?.close();
      emit('included');
      return;
    }
    const result = await createOnce<{ id: string }>('collections/' + props.collection + '/drafts', {
      name: name.value.trim(),
      profile_id: targetProfile.value,
      asset_ids: frames.map((f) => f.asset_id),
      frames,
      ...(props.frame ? { require_included: true } : {}),
    });
    dialog.value?.close();
    if (props.frame) {
      destinationId.value = result.id;
      notice.value = 'Кадр включён в набор «' + name.value.trim() + '»';
      emit('included');
      return;
    }
    emit('clear');
    await router.push({
      name: 'drafts',
      params: { collection: props.collection },
      query: { draft: result.id },
    });
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось сохранить состав набора.';
  } finally {
    busy.value = false;
  }
}
defineExpose({ open });
</script>
<template>
  <div
    class="selection-actions"
    :class="{ 'frame-action': frame }"
  >
    <button
      type="button"
      ref="trigger"
      class="compose-button"
      :aria-describedby="help"
      :disabled="!!frame && busy"
      aria-haspopup="dialog"
      @click="open"
    >
      <component
        :is="frame && notice ? Check : FolderPlus"
        :size="17"
      />{{
        frame ? 'Включить в набор' : preparedOnly ? 'Собрать из готовых кадров' : 'Создать набор'
      }}
      <span v-if="!preparedOnly && !frame">{{ ids?.length }}</span>
    </button>
    <AppTooltip
      :id="help"
      :anchor="trigger"
      :title="
        frame ? 'Включить в набор' : preparedOnly ? 'Собрать из готовых кадров' : 'Создать набор'
      "
      :description="
        frame
          ? notice ||
            'Выберите набор коллекции и изображение, которое войдёт в него вместе с описанием.'
          : preparedOnly
            ? 'Объедините изображения и сохранённые описания из однокадровых наборов.'
            : 'Выберите готовые кадры и проверьте, какие описания войдут в набор.'
      "
    />
    <button
      v-if="!preparedOnly && !frame"
      type="button"
      class="clear-selection"
      aria-label="Снять выделение"
      title="Снять выделение"
      @click="emit('clear')"
    >
      <X :size="14" />
    </button>
  </div>
  <p
    v-if="frame && notice"
    class="membership-notice"
    role="status"
  >
    {{ notice }}
  </p>
  <dialog
    ref="dialog"
    class="composer"
    :aria-labelledby="title"
    @keydown.esc.stop
    @cancel="pending && $event.preventDefault()"
    @close="request++"
  >
    <form @submit.prevent="create">
      <header>
        <span class="folder"><FolderPlus :size="22" /></span>
        <h2 :id="title">{{ heading }}</h2>
        <button
          type="button"
          class="close"
          :disabled="pending"
          aria-label="Закрыть"
          @click="dialog?.close()"
        >
          <X :size="19" />
        </button>
      </header>
      <div class="settings">
        <FrameDraftDestination
          v-if="frame"
          v-model="destinationId"
          :drafts="destinations"
          :disabled="pending || loading"
          class="destination-field"
        />
        <label v-if="creating"
          >Название набора<input
            ref="nameField"
            v-model="name"
            required
            maxlength="255"
            :disabled="pending"
        /></label>
        <label v-if="creating && (preparedOnly || frame)"
          >Профиль набора<AppSelect
            v-model="chosenProfile"
            :disabled="pending || loading"
            required
          >
            <option
              value=""
              disabled
            >
              Выберите профиль обучения
            </option>
            <option
              v-for="p in profiles.filter((p) => p.selectable)"
              :key="p.id"
              :value="p.id"
            >
              {{ p.family }}
            </option>
          </AppSelect></label
        >
        <div
          v-else-if="creating"
          class="profile"
        >
          <Layers3 :size="15" />{{ preference.profile.value?.family || preference.id.value }}
        </div>
        <AiToolkitGuideLink
          v-if="creating && targetProfile"
          :profile="targetProfile"
          target="_blank"
          rel="noopener noreferrer"
          aria-label="Настройка AI Toolkit (в новой вкладке)"
        />
      </div>
      <section
        ref="frameList"
        class="body"
        aria-label="Состав набора"
      >
        <p
          v-if="loading"
          role="status"
        >
          Загружаем готовые кадры и описания…
        </p>
        <div
          v-if="error"
          class="error"
          role="alert"
        >
          {{ error }}
          <button
            class="secondary"
            type="button"
            @click="load"
          >
            Обновить список
          </button>
        </div>
        <template v-if="!loading && !error">
          <p
            v-if="preparedOnly"
            class="summary-note"
          >
            {{
              assets.length
                ? 'Каждый исходник войдёт один раз, с описанием выбранного изображения. Кадры с несколькими вариантами показаны первыми.'
                : 'Пока нет готовых кадров с подтверждённым описанием в однокадровых наборах.'
            }}
          </p>
          <div
            v-if="!frame"
            class="counts"
          >
            <h3>Состав набора</h3>
            <span>Готовых кадров · {{ prepared }}</span
            ><span v-if="toCrop">К обрезке · {{ toCrop }}</span
            ><span v-if="!preparedOnly && assets.length > prepared + toCrop"
              >Исходников · {{ assets.length - prepared - toCrop }}</span
            >
          </div>
          <p
            v-if="block"
            role="alert"
          >
            Включение недоступно. {{ assets[0]?.block_message ?? 'Проверьте исходный кадр.' }}
          </p>
          <div
            v-else-if="membership && assets[0]"
            class="saved-member"
          >
            <img
              :src="'/api/media/' + (membership.artifact_id || assets[0].thumbnail || assets[0].id)"
              alt=""
            />
            <div>
              <strong>{{ assets[0].name }}</strong>
              <p>
                {{
                  membership.included
                    ? 'Кадр уже включён в этот набор.'
                    : 'В наборе сохранён этот кадр. Его можно снова включить.'
                }}
              </p>
              <p v-if="membership.transform_spec && !membership.artifact_id">
                Готового изображения пока нет. На миниатюре показан исходник.
              </p>
              <small>{{ membership.caption || 'Сохранённого описания пока нет.' }}</small>
            </div>
          </div>
          <template v-else-if="!frame || destinationId">
            <DraftFrameChoice
              v-for="a in assets"
              :key="a.id"
              v-model="choices[a.id]"
              v-model:accepted="accepted[a.id]"
              v-model:included="included[a.id]"
              :prepared-only="preparedOnly"
              :in-workspace="!!frame"
              :asset="a"
              :initial-open="
                !frame &&
                ((preparedOnly && a.variants.length > 1) || (!preparedOnly && assets.length === 1))
              "
              :busy="pending"
              :refresh-asset="() => refreshAsset(a.id)"
              @working="updatingFrame = $event"
              @reveal="revealCard"
              @removed="removed(a, $event)"
            />
          </template>
          <p
            v-else
            class="summary-note"
          >
            Выберите набор для кадра «{{ assets[0]?.name }}».
          </p>
        </template>
      </section>
      <footer>
        <span v-if="missingApproval">Подтвердите выбранные дорисовки</span
        ><span v-else-if="members.length > 2000">Выберите до 2000 кадров для одного набора</span
        ><button
          type="button"
          class="secondary"
          :disabled="pending"
          @click="dialog?.close()"
        >
          {{ membership?.included ? 'Закрыть' : 'Отмена' }}</button
        ><button
          v-if="!membership?.included"
          type="submit"
          class="primary"
          :disabled="!canCreate"
        >
          {{ busy ? 'Сохраняем…' : creating ? 'Создать набор' : 'Включить кадр' }}
        </button>
      </footer>
    </form>
  </dialog>
</template>
<style scoped>
.frame-action {
  flex: none;
}
.membership-notice {
  margin: 0;
  font-size: 0.8rem;
  overflow-wrap: anywhere;
}
.settings .destination-field {
  flex-basis: 100%;
}
.saved-member {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px;
  background: white;
  border: 1px solid var(--line);
  border-radius: 10px;
  overflow-wrap: anywhere;
}
.saved-member img {
  flex: none;
  width: 68px;
  height: 72px;
  object-fit: contain;
  background: #f0edf3;
  border-radius: 6px;
}
.saved-member p {
  margin: 3px 0;
  font-size: 0.88rem;
}
.saved-member small {
  color: var(--muted);
  white-space: pre-wrap;
}
.selection-actions {
  display: inline-flex;
  align-items: center;
  color: #fff;
  background: #624283;
  border-radius: 8px;
}
.compose-button,
.clear-selection,
.close,
.folder,
.profile {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
}
.compose-button {
  min-height: 34px;
  padding: 0 10px;
  color: inherit;
  font-weight: 650;
}
.compose-button span {
  background: #ffffff26;
  padding: 1px 5px;
  border-radius: 4px;
}
.clear-selection {
  border-inline-start: 1px solid #ffffff50;
  width: 28px;
  height: 24px;
  color: inherit;
}
.composer {
  width: min(760px, calc(100vw - 24px));
  max-width: 100%;
  max-height: min(86dvh, 900px);
  padding: 0;
  border: 1px solid var(--line);
  border-radius: 16px;
  background: white;
  color: var(--ink);
  box-shadow: 0 24px 70px #211a3040;
  overflow: hidden;
}
.composer::backdrop {
  background: #231a30a6;
}
.composer form {
  display: flex;
  flex-direction: column;
  max-height: inherit;
  margin: 0;
}
.composer header,
.composer footer,
.settings,
.counts {
  display: flex;
  align-items: center;
  gap: 10px;
}
.composer header {
  padding: 18px 20px 8px;
}
.folder {
  background: #f1eafa;
  color: #704d94;
  width: 38px;
  height: 38px;
  border-radius: 11px;
}
.composer h2,
.composer h3 {
  margin: 0;
}
.composer h2 {
  font-size: 1.28rem;
}
.composer h3 {
  font-size: 0.95rem;
}
.close {
  margin-left: auto;
  width: 32px;
  height: 32px;
  border-radius: 6px;
}
.close:hover {
  background: #f1eff2;
}
.settings {
  padding: 8px 20px 16px;
  flex-wrap: wrap;
  align-items: end;
}
.settings label {
  display: grid;
  gap: 4px;
  flex: 1;
  min-width: 145px;
  font-size: 0.81rem;
  font-weight: 600;
}
.settings input {
  width: 100%;
  min-height: 36px;
}
.profile {
  color: #63477e;
  background: #f4eff8;
  border-radius: 7px;
  padding: 8px;
  font-size: 0.82rem;
}
.body {
  padding: 14px 20px;
  overflow: auto;
  overscroll-behavior: contain;
  min-height: 0;
  background: #f7f6f8;
  border-block: 1px solid var(--line);
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.body > * {
  flex: none;
}
.counts {
  flex-wrap: wrap;
  margin-bottom: 3px;
}
.counts h3 {
  margin-right: auto;
}
.counts span,
.summary-note,
.composer footer span {
  font-size: 0.8rem;
  color: var(--muted);
}
.summary-note {
  margin: 0;
}
.composer footer {
  padding: 12px 20px;
  justify-content: flex-end;
  flex-wrap: wrap;
}
.composer footer span {
  margin-right: auto;
}
.error {
  color: #943b4b;
}
@media (max-width: 550px) {
  .composer {
    max-height: 94dvh;
  }
  .composer header,
  .settings,
  .body,
  .composer footer {
    padding-inline: 12px;
  }
  .settings {
    gap: 7px;
  }
}
</style>
