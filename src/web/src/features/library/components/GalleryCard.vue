<script setup lang="ts">
import {
  Check,
  Image as ImageIcon,
  RotateCcw,
  Trash2,
  PencilRuler,
  TriangleAlert,
} from 'lucide-vue-next';
import FrameCropOverlay from './FrameCropOverlay.vue';
import FramePreparationBadge from './FramePreparationBadge.vue';
import { usePreparationProfile } from '../api/preparationProfiles';
import { collectionFrameCrop, needsOutpaint } from './cropFrame';
import { useCollectionCrop } from '../api/collectionCrop';
import { computed, ref, watchEffect } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { processingLabels, type Asset } from '../api/images';
const props = defineProps<{
  asset: Asset;
  collection: string;
  to: RouteLocationRaw;
  trash: boolean;
  showFrames: boolean;
  reviewCaption?: boolean;
  previewFile?: File;
}>();
const { profile, id: profileId } = usePreparationProfile(props.collection);
const { snapshot } = useCollectionCrop(props.collection);
const drafts = computed(() =>
  props.reviewCaption
    ? props.asset.draft_preparation
        .filter((d) => d.remaining.includes('confirm_caption'))
        .map((d) => ({ ...d, remaining: ['confirm_caption'] }))
    : props.asset.draft_preparation,
);
const crop = computed(() => {
  const a = props.asset;
  if (!props.showFrames || props.trash || !a.thumbnail_id) {
    return null;
  }
  const source =
    a.frame_crop?.source ??
    (a.normalized_width && a.normalized_height
      ? ([a.normalized_width, a.normalized_height] as const)
      : null);
  return source
    ? collectionFrameCrop(
        [...source],
        a.frame_crop ?? null,
        profile.value,
        snapshot.value?.crop_resolution,
      )
    : null;
});
const extended = computed(() => crop.value && needsOutpaint(crop.value.source, crop.value.rect));
const localPreview = ref('');
watchEffect((onCleanup) => {
  localPreview.value = '';
  if (props.previewFile && !props.asset.thumbnail_id && !props.trash) {
    const url = URL.createObjectURL(props.previewFile);
    localPreview.value = url;
    onCleanup(() => URL.revokeObjectURL(url));
  }
});
const selected = defineModel<string[]>({ required: true });
const emit = defineEmits<{ remove: []; restore: []; edit: []; addToDraft: [] }>();
</script>
<template>
  <article
    class="gallery-card"
    :class="{ picked: !trash && selected.includes(asset.id) }"
    :data-asset="asset.id"
  >
    <component
      :is="trash ? 'div' : 'RouterLink'"
      v-bind="trash ? {} : { to }"
      class="asset-link"
    >
      <div
        class="tile-preview"
        :class="{ framed: !!crop, extended }"
      >
        <img
          v-if="!trash && (asset.thumbnail_id || localPreview)"
          :src="asset.thumbnail_id ? '/api/media/' + asset.thumbnail_id : localPreview"
          loading="lazy"
          decoding="async"
          draggable="false"
          alt=""
        />
        <ImageIcon
          v-else
          :size="30"
          aria-hidden="true"
        />
        <FrameCropOverlay
          v-if="crop"
          :thumbnail="extended ? '/api/media/' + asset.thumbnail_id : undefined"
          :suggested="crop !== asset.frame_crop"
          :source="crop.source"
          :rect="crop.rect"
        />
      </div>
      <div class="asset-caption">
        <strong :title="asset.original_name">{{ asset.original_name }}</strong>
        <div class="asset-meta">
          <span>{{ asset.width }} × {{ asset.height }}</span>
          <span
            v-if="asset.processing !== 'ready' || trash"
            class="asset-status"
            :data-status="asset.processing"
            >{{ processingLabels[asset.processing] ?? asset.processing }}</span
          >
          <span
            v-if="asset.warning"
            title="Некорректный ICC-профиль"
            aria-label="Некорректный ICC-профиль"
            ><TriangleAlert :size="13"
          /></span>
        </div>
      </div>
    </component>
    <FramePreparationBadge
      v-if="!trash && (asset.processing === 'ready' || reviewCaption)"
      class="card-preparation"
      :collection="collection"
      :asset="asset.id"
      :drafts="drafts"
      :preferred-profile="profileId"
      :caption-review="reviewCaption"
      @add="emit('addToDraft')"
    />
    <label
      v-if="!trash"
      class="asset-control asset-select"
      :title="'Выбрать ' + asset.original_name"
    >
      <input
        v-model="selected"
        type="checkbox"
        :value="asset.id"
        :aria-label="'Выбрать ' + asset.original_name"
      />
      <Check
        :size="16"
        aria-hidden="true"
      />
    </label>
    <button
      v-if="!trash"
      type="button"
      class="asset-control asset-edit"
      :aria-label="'Работать с кадром ' + asset.original_name"
      title="Работать с кадром"
      @click="emit('edit')"
    >
      <PencilRuler
        :size="16"
        aria-hidden="true"
      />
    </button>
    <button
      type="button"
      class="asset-control asset-action"
      :aria-label="'Удалить ' + asset.original_name"
      title="Удалить изображение"
      @click="emit('remove')"
    >
      <Trash2
        :size="15"
        aria-hidden="true"
      />
    </button>
    <button
      v-if="trash"
      type="button"
      class="asset-control asset-restore"
      :aria-label="'Восстановить ' + asset.original_name"
      title="Восстановить"
      @click="emit('restore')"
    >
      <RotateCcw
        :size="15"
        aria-hidden="true"
      />
    </button>
  </article>
</template>
<style scoped>
.gallery-card {
  display: flex;
  flex-direction: column;
  position: relative;
  min-width: 0;
  overflow: hidden;
  border-radius: 11px;
  background: #393541;
}
.asset-link {
  display: grid;
  place-items: center;
  position: relative;
  flex: 1;
  min-height: 0;
  color: white;
}
.card-preparation {
  flex: none;
  padding: 3px 7px 5px;
  background: #302c38;
}
.tile-preview {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
}
.asset-link:has(.framed) {
  grid-template-rows: minmax(0, 1fr) auto;
  place-items: stretch;
}
.tile-preview.framed,
.asset-link:has(.framed) .asset-caption {
  position: relative;
  inset: auto;
  min-height: 0;
}
.tile-preview.extended > img {
  visibility: hidden;
}
.tile-preview.framed img {
  object-fit: contain;
}
.asset-link img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.asset-link:focus-visible {
  outline: 3px solid white;
  outline-offset: -5px;
}
.gallery-card.picked::after {
  content: '';
  position: absolute;
  inset: 0;
  border: 3px solid #ad8ee4;
  border-radius: inherit;
  pointer-events: none;
}
.asset-caption {
  position: absolute;
  inset: auto 0 0;
  padding: 7px 10px 8px;
  display: grid;
  gap: 3px;
  background: rgba(22, 20, 29, 0.77);
  color: white;
  line-height: 1.15;
}
.asset-caption strong {
  font-size: 0.84rem;
  font-weight: 650;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.asset-meta {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  column-gap: 8px;
  row-gap: 2px;
  color: #f1eef5;
  font-size: 0.73rem;
  font-variant-numeric: tabular-nums;
}
.asset-status {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}
.asset-status::before {
  content: '';
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: #ffcf80;
}
.asset-status[data-status='ready']::before {
  background: #9ee3b6;
}
.asset-status[data-status='failed']::before {
  background: #ffa7a9;
}
.asset-control {
  position: absolute;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  min-height: 0;
  padding: 0;
  margin: 0;
  top: 7px;
  border-radius: 7px;
  background: rgba(26, 23, 34, 0.76);
  border: 1px solid rgba(255, 255, 255, 0.52);
  color: white;
  cursor: pointer;
}
.asset-control:hover {
  background: #3e344c;
  color: white;
}
.asset-control:focus-visible,
.asset-select:focus-within {
  outline: 2px solid white;
  outline-offset: 2px;
}
.asset-select,
.asset-restore,
.asset-edit {
  left: 7px;
}
.asset-edit {
  top: 42px;
}
.asset-action {
  right: 7px;
}
.asset-select input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  margin: 0;
  width: 100%;
  height: 100%;
}
.asset-select::before {
  content: '';
  width: 13px;
  height: 13px;
  border: 1.5px solid white;
  border-radius: 3px;
}
.asset-select svg {
  display: none;
}
.asset-select:has(:checked) {
  background: #7050a6;
}
.asset-select:has(:checked)::before {
  display: none;
}
.asset-select:has(:checked) svg {
  display: block;
}
</style>
