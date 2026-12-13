<script setup lang="ts">
import { Image as ImageIcon, SquarePen } from 'lucide-vue-next';
import FramePreparationBadge from './FramePreparationBadge.vue';
import type { DraftFrame } from '../api/drafts';

defineProps<{
  frame: DraftFrame;
  collection: string;
  draft: string;
  name: string;
  profile: string;
  block?: string;
  editing: boolean;
  dirty: boolean;
  busy: boolean;
}>();
const emit = defineEmits<{
  edit: [];
  revisit: [];
  toggle: [key: 'included' | 'pinned', e: Event];
}>();
</script>
<template>
  <article
    class="frame-row"
    :class="{ editing }"
    :id="'draft-frame-' + frame.id"
    :aria-label="frame.name"
  >
    <div class="row-main">
      <div class="thumb">
        <img
          v-if="frame.artifact_id || frame.thumbnail_id"
          :src="'/api/media/' + (frame.artifact_id ?? frame.thumbnail_id)"
          alt=""
          loading="lazy"
        /><ImageIcon
          v-else
          :size="22"
          aria-hidden="true"
        />
      </div>
      <div class="identity">
        <strong>{{ frame.name }}</strong>
        <FramePreparationBadge
          :collection="collection"
          :asset="frame.asset_id"
          in-draft
          :disabled="dirty"
          :drafts="[
            {
              draft_id: draft,
              item_id: frame.id,
              name,
              profile_id: profile,
              remaining: frame.remaining,
            },
          ]"
          @revisit="emit('revisit')"
        />
      </div>
      <div class="membership">
        <label
          data-preparation="include"
          tabindex="-1"
          ><input
            type="checkbox"
            :checked="frame.included"
            :disabled="busy || !!frame.technical_block"
            @change="emit('toggle', 'included', $event)"
          />Включить в набор</label
        >
        <label
          ><input
            type="checkbox"
            :checked="frame.pinned"
            :disabled="busy"
            @change="emit('toggle', 'pinned', $event)"
          />Закрепить при подборе</label
        >
      </div>
      <button
        type="button"
        class="secondary edit"
        aria-haspopup="dialog"
        :disabled="dirty && !editing"
        @click="emit('edit')"
      >
        <SquarePen
          :size="16"
          aria-hidden="true"
        />Редактировать кадр
      </button>
    </div>
    <p
      v-if="block"
      data-preparation="file"
      tabindex="-1"
      class="block"
    >
      {{ block }}
    </p>
  </article>
</template>
<style scoped>
.frame-row {
  border: 1px solid var(--line);
  border-radius: 11px;
  background: white;
  min-width: 0;
}
.frame-row.editing {
  border-color: #bda4d4;
}
.row-main {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px;
}
.thumb {
  width: 68px;
  height: 74px;
  flex: none;
  border-radius: 7px;
  background: #eeeaf2;
  color: #8a7b94;
  display: grid;
  place-items: center;
  overflow: hidden;
}
.thumb img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  background: #38313e;
}
.identity {
  min-width: 0;
  flex: 1;
  display: grid;
  gap: 6px;
  justify-items: start;
}
.identity strong {
  overflow-wrap: anywhere;
  line-height: 1.25;
  font-size: 0.9rem;
}
.identity :deep(.preparation-badge) {
  max-width: 100%;
}
.membership {
  display: grid;
  gap: 4px;
}
.membership label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 0.79rem;
}
.membership input {
  width: 15px;
  height: 15px;
  margin: 0;
  accent-color: var(--violet);
}
.edit {
  font-size: 0.8rem;
}
.block {
  margin: 0 12px 10px;
  font-size: 0.82rem;
  overflow-wrap: anywhere;
  color: #824721;
}
@container draft-content (max-width: 620px) {
  .row-main {
    display: grid;
    grid-template-columns: 48px minmax(0, 1fr) auto;
    gap: 9px;
  }
  .thumb {
    width: 48px;
    height: 52px;
  }
  .membership {
    grid-column: 2;
    grid-row: 2;
    display: flex;
    flex-wrap: wrap;
  }
  .edit {
    grid-column: 3;
    grid-row: 1 / 3;
    max-width: 120px;
  }
}
@container draft-content (max-width: 410px) {
  .row-main {
    grid-template-columns: 48px minmax(0, 1fr);
  }
  .membership {
    grid-column: 1 / -1;
    grid-row: auto;
  }
  .edit {
    grid-column: 1 / -1;
    grid-row: auto;
    max-width: none;
    justify-self: start;
  }
  .identity :deep(.indicator span) {
    white-space: normal;
  }
}
</style>
