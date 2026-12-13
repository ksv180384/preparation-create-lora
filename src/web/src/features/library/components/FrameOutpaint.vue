<script setup lang="ts">
import { ref, watch } from 'vue';
import OutpaintSeedForm from './OutpaintSeedForm.vue';
import { prepareFrame } from './prepareFrame';
import { createOnce } from '../../../shared/api/apiData';
import type { FrameCrop, SavedGeometry } from './cropFrame';
import { useMaskCropTools } from './maskCropTools';

const props = defineProps<{
  asset: string;
  previous: boolean;
  matched: boolean;
  frame: FrameCrop;
  destination?: { draft: string; item: string; version: number; plan: SavedGeometry | null };
  version: number;
  protectionId: string | null;
  ready: boolean;
  refresh: (item?: string) => Promise<void>;
}>();
const { saveForProcessing, protection, edgeConflict, crop, profileId } = useMaskCropTools();
const busy = ref(false);
const seed = ref<number | ''>(42);
const error = ref('');
defineExpose({ generate });
watch([() => props.frame, () => props.destination?.item, protection], () => {
  error.value = '';
});
async function generate() {
  if (props.matched || busy.value || !props.ready || edgeConflict.value || seed.value === '') {
    return;
  }
  busy.value = true;
  error.value = '';
  const frame = props.frame,
    dest = props.destination,
    requestedSeed = seed.value;
  let preparedItem: string | undefined;
  let failure = '';
  try {
    if (!(await saveForProcessing())) {
      throw new Error('Сначала повторите сохранение рамки.');
    }
    const protectionId = props.protectionId;
    if (!protectionId) {
      throw new Error('Сначала сохраните маску персонажа.');
    }
    const saved = await prepareFrame(
      props.asset,
      frame,
      dest,
      props.version,
      protectionId,
      'canvas',
      () =>
        frame === crop.value &&
        !edgeConflict.value &&
        dest?.item === props.destination?.item &&
        props.ready &&
        props.protectionId === protectionId,
      profileId.value,
    );
    const item = dest?.item ?? saved.item_id!;
    preparedItem = item;
    if (
      frame === crop.value &&
      !edgeConflict.value &&
      props.ready &&
      dest?.item === props.destination?.item
    ) {
      await createOnce(
        'drafts/' + (dest?.draft ?? saved.draft_id) + '/items/' + item + '/outpaint',
        { expected_version: saved.version, plan_key: saved.plan.key, seed: requestedSeed },
      );
    }
  } catch (e) {
    failure = e instanceof Error ? e.message : 'Не удалось запустить ComfyUI.';
  } finally {
    await props.refresh(preparedItem);
    error.value = failure;
    busy.value = false;
  }
}
</script>
<template>
  <div class="outpaint">
    <OutpaintSeedForm
      v-if="!matched && ready"
      v-model="seed"
      :variant="false"
      :busy="busy"
      :label="busy ? 'Готовим дорисовку…' : previous ? 'Дорисовать по текущей рамке' : undefined"
      @start="generate"
    />
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
  </div>
</template>
<style scoped>
.outpaint:empty {
  display: none;
}
.outpaint p {
  font-size: 0.86rem;
  margin: 7px 0;
}
</style>
