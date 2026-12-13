<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, useId, useTemplateRef, watch } from 'vue';
import { ChevronDown, Check, Trash2, ZoomIn, ZoomOut } from 'lucide-vue-next';
import {
  exactCropChoice,
  variantKey,
  workspaceCrop,
  type FrameOptions,
  type FrameVariant,
} from '../api/draftFrameOptions';
import { profiles, universalProfile } from '../api/preparationProfiles';
import FrameVariantDeleteConfirm from './FrameVariantDeleteConfirm.vue';
import CroppedFrameImage from './CroppedFrameImage.vue';
import DraftMaskReview from './DraftMaskReview.vue';

const props = defineProps<{
  asset: FrameOptions;
  busy: boolean;
  initialOpen: boolean;
  preparedOnly?: boolean;
  inWorkspace?: boolean;
  refreshAsset: () => Promise<void>;
}>();
const choice = defineModel<string | null>({ required: true });
const accepted = defineModel<boolean>('accepted', { required: true });
const included = defineModel<boolean>('included', { default: true });
const emit = defineEmits<{
  removed: [id: string];
  working: [value: boolean];
  reveal: [card: HTMLElement];
}>();
const refreshError = ref('');
const confirmedMask = ref(false);
const card = useTemplateRef('card');
const maskStatus = useTemplateRef('maskStatus');
watch(
  () => props.asset.mask_review?.revision,
  async (current) => {
    if (current) {
      confirmedMask.value = false;
    } else if (confirmedMask.value) {
      const exactCrop = exactCropChoice(props.asset);
      if (exactCrop) {
        choice.value = exactCrop;
      }
      expanded.value = true;
      await nextTick();
      maskStatus.value?.focus({ preventScroll: true });
      if (card.value) {
        emit('reveal', card.value);
      }
    }
  },
);
async function reloadOptions() {
  if (props.busy) {
    return;
  }
  emit('working', true);
  refreshError.value = '';
  try {
    await props.refreshAsset();
  } catch (e) {
    refreshError.value = e instanceof Error ? e.message : 'Не удалось обновить варианты.';
  } finally {
    emit('working', false);
  }
}
const expanded = ref(props.initialOpen);
const enlarged = ref(false);
const thumbButton = useTemplateRef('thumbButton');
const variantsButton = useTemplateRef('variantsButton');
const panelId = useId();
const confirmId = useId();
const pending = shallowRef<{ variant: FrameVariant; trigger: HTMLButtonElement }>();
const selected = computed(() => props.asset.variants.find((v) => variantKey(v) === choice.value));
const crop = computed(() => workspaceCrop(props.asset));
const selectedCrop = computed(() =>
  crop.value?.key && crop.value.key === choice.value ? crop.value : null,
);
const variantCount = computed(() => props.asset.variants.length + Number(!!crop.value));
const cropLabel = computed(() =>
  crop.value?.adjusted ? 'Обрезка с учётом маски' : 'Результат из рабочего окна',
);
const cropMessages: Record<string, string> = {
  CONFIRM_MASK: 'Для обрезки нужно подтвердить маску персонажа.',
  MISSING_MASK: 'Чтобы подготовить обрезку, выделите персонажа во вкладке «Маска».',
  MASK_SIZE_CHANGED:
    'Размер маски отличается от размера изображения. Обновите маску в рабочем окне.',
  PROTECTED_CROP:
    'Рамка слишком мала для маски с защитным отступом. Увеличьте рамку в рабочем окне.',
  NEEDS_OUTPAINT: 'Рамка выходит за исходник. Сначала дорисуйте фон в рабочем окне.',
};
const cropNote = computed(() => {
  if (crop.value?.reason) {
    return cropMessages[crop.value.reason] ?? 'Проверьте рамку в рабочем окне.';
  }
  return crop.value?.adjusted
    ? 'Для защитного отступа рамку можно немного сдвинуть. Выберите вариант «Обрезка с учётом маски».'
    : '';
});
const description = computed(() => selected.value?.caption ?? props.asset.caption);
const thumb = computed(() => selected.value?.artifact ?? props.asset.thumbnail ?? props.asset.id);
const date = new Intl.DateTimeFormat('ru', {
  day: 'numeric',
  month: 'short',
  hour: '2-digit',
  minute: '2-digit',
});
function label(v: FrameVariant) {
  if (v.matches_adjusted_crop) {
    return 'Обрезка с учётом маски';
  }
  return v.kind === 'canvas' ? 'Дорисовка' : 'Обрезка';
}
const states = {
  ready: 'Готов',
  stale: 'Маска изменилась',
  candidate: 'Требует принятия',
  rejected: 'Отклонён',
  invalid: 'Проверка не пройдена',
};
watch(choice, () => {
  accepted.value = false;
});
function toggleRemoval(variant: FrameVariant, event: MouseEvent) {
  const trigger = event.currentTarget as HTMLButtonElement;
  pending.value = pending.value?.trigger === trigger ? undefined : { variant, trigger };
}
async function removed(id: string) {
  pending.value = undefined;
  emit('removed', id);
  await nextTick();
  (variantsButton.value ?? thumbButton.value)?.focus({ preventScroll: true });
}
</script>
<template>
  <article
    ref="card"
    class="frame-choice"
  >
    <div class="summary">
      <input
        v-if="preparedOnly"
        type="checkbox"
        v-model="included"
        :disabled="busy"
        :aria-label="'Включить ' + asset.name"
        title="Включить в общий набор"
      />
      <button
        ref="thumbButton"
        type="button"
        class="thumb"
        :aria-expanded="enlarged"
        :aria-label="enlarged ? 'Свернуть изображение' : 'Увеличить кадр'"
        :title="enlarged ? 'Свернуть изображение' : 'Увеличить кадр'"
        @click="enlarged = !enlarged"
      >
        <CroppedFrameImage
          v-if="selectedCrop"
          :asset="asset.thumbnail ?? selectedCrop.normalized"
          :frame="selectedCrop.frame"
          :name="cropLabel"
        />
        <img
          v-else
          :src="'/api/media/' + thumb"
          loading="lazy"
          alt=""
        />
        <component
          :is="enlarged ? ZoomOut : ZoomIn"
          :size="16"
        />
      </button>
      <div class="details">
        <strong>{{ asset.name }}</strong>
        <span>{{
          selectedCrop
            ? cropLabel + ' · ' + selectedCrop.frame.target.join(' × ')
            : selected
              ? label(selected) + ' · ' + selected.target.join(' × ')
              : 'Исходное изображение'
        }}</span>
        <small v-if="!expanded">{{ description || 'Описание отсутствует' }}</small>
        <p
          v-if="confirmedMask && !asset.mask_review"
          ref="maskStatus"
          role="status"
          tabindex="-1"
          class="mask-status"
        >
          <Check :size="15" />Маска подтверждена
        </p>
      </div>
      <button
        v-if="variantCount"
        ref="variantsButton"
        type="button"
        class="variants-button"
        :aria-expanded="expanded"
        :aria-controls="panelId"
        :disabled="busy"
        @click="expanded = !expanded"
      >
        Варианты · {{ variantCount
        }}<ChevronDown
          :size="15"
          :class="{ turned: expanded }"
        />
      </button>
    </div>
    <CroppedFrameImage
      v-if="enlarged && selectedCrop"
      class="large-preview"
      :asset="selectedCrop.normalized"
      :frame="selectedCrop.frame"
      :name="asset.name + ' · ' + cropLabel"
    />
    <img
      v-else-if="enlarged"
      class="large-preview"
      :src="'/api/media/' + (selected?.artifact ?? asset.id)"
      :alt="asset.name"
    />
    <div
      v-if="expanded && variantCount"
      :id="panelId"
      class="choice-panel"
    >
      <div
        class="variants"
        role="group"
        :aria-label="'Выбор изображения для ' + asset.name"
      >
        <div
          v-if="crop"
          class="tile"
          :class="{ chosen: !!selectedCrop }"
        >
          <button
            type="button"
            class="pick"
            :disabled="busy || !crop.key"
            :aria-pressed="!!selectedCrop"
            @click="choice = crop.key"
          >
            <CroppedFrameImage
              class="crop-image"
              :asset="asset.thumbnail ?? crop.normalized"
              :frame="crop.frame"
              :name="cropLabel"
            />
            <span class="tile-copy"
              ><strong>{{ cropLabel }}</strong
              ><span>{{ crop.frame.target.join(' × ') }}</span
              ><small>{{
                crop.key ? 'Обрежем при добавлении в набор' : 'Требует подготовки'
              }}</small></span
            >
            <Check
              v-if="selectedCrop"
              class="check"
              :size="20"
            />
          </button>
        </div>
        <div
          v-for="(v, i) in asset.variants"
          :key="variantKey(v)"
          class="tile"
          :class="{ chosen: choice === variantKey(v) }"
        >
          <button
            type="button"
            class="pick"
            :aria-label="'Выбрать вариант ' + (i + 1) + ' · ' + asset.name"
            :aria-pressed="choice === variantKey(v)"
            :disabled="busy || v.status === 'invalid' || v.status === 'rejected'"
            @click="choice = variantKey(v)"
          >
            <img
              :src="'/api/media/' + v.artifact"
              loading="lazy"
              alt=""
            />
            <span class="tile-copy"
              ><strong>{{ label(v) }} · {{ i + 1 }}</strong
              ><span>{{ v.target.join(' × ') }} · {{ states[v.status] }}</span
              ><small v-if="v.matches_workspace && !preparedOnly">По рамке рабочего окна</small
              ><small v-if="preparedOnly">{{
                profiles.find((p) => p.id === (v.profile_id || universalProfile))?.family ??
                v.profile_id
              }}</small
              ><small>{{ date.format(new Date(v.created_at)) }}</small></span
            >
            <Check
              v-if="choice === variantKey(v)"
              class="check"
              :size="20"
            />
          </button>
          <button
            v-if="!preparedOnly && !inWorkspace"
            type="button"
            class="remove"
            :disabled="busy"
            :aria-label="'Удалить вариант ' + (i + 1) + ' · ' + asset.name"
            :aria-expanded="pending?.variant === v"
            :aria-controls="pending?.variant === v ? confirmId : undefined"
            title="Удалить вариант"
            @click="toggleRemoval(v, $event)"
          >
            <Trash2 :size="15" />
          </button>
          <FrameVariantDeleteConfirm
            v-if="pending?.variant === v"
            :id="confirmId"
            :asset-id="asset.id"
            :artifact="v.artifact"
            :position="i + 1"
            :trigger="pending.trigger"
            @dismiss="pending = undefined"
            @deleting="emit('working', $event)"
            @removed="removed"
          />
        </div>
        <div
          v-if="!preparedOnly"
          class="tile"
          :class="{ chosen: choice === null }"
        >
          <button
            type="button"
            class="pick"
            :aria-pressed="choice === null"
            :disabled="busy"
            @click="choice = null"
          >
            <img
              :src="'/api/media/' + (asset.thumbnail || asset.id)"
              loading="lazy"
              alt=""
            /><span class="tile-copy"><strong>Исходное изображение</strong></span
            ><Check
              v-if="choice === null"
              class="check"
              :size="20"
            />
          </button>
        </div>
      </div>
      <p class="caption">
        <strong>Описание выбранного кадра</strong
        >{{ description || 'Для этого изображения пока нет сохранённого описания.' }}
      </p>
    </div>
    <div
      v-if="cropNote && !selectedCrop && (!asset.mask_review || inWorkspace)"
      class="notice crop-notice"
    >
      <span>{{ cropNote }}</span>
      <template v-if="crop?.reason && !inWorkspace">
        <RouterLink
          :to="{
            name: 'viewer',
            params: { asset: asset.id },
            hash: crop.reason === 'PROTECTED_CROP' ? '#crop' : '#mask',
          }"
          target="_blank"
          rel="noopener"
          >Открыть кадр</RouterLink
        >
        <button
          type="button"
          :disabled="busy"
          @click="reloadOptions"
        >
          Обновить варианты
        </button>
      </template>
    </div>
    <p
      v-if="refreshError"
      class="notice"
      role="alert"
    >
      {{ refreshError }}
    </p>
    <DraftMaskReview
      v-if="asset.mask_review && !inWorkspace"
      :key="asset.mask_review.revision + asset.mask_review.normalized"
      :asset="asset.id"
      :name="asset.name"
      :review="asset.mask_review"
      :busy="busy"
      :refresh="refreshAsset"
      @working="emit('working', $event)"
      @confirmed="confirmedMask = true"
    />
    <label
      v-if="selected?.status === 'candidate'"
      class="accept"
      ><input
        v-model="accepted"
        type="checkbox"
        :disabled="busy"
      />Принять эту дорисовку для набора</label
    >
    <p
      v-if="selected?.status === 'candidate' && selected.signals.length"
      class="notice"
    >
      Проверьте качество дорисовки по изображению перед принятием.
    </p>
    <p
      v-if="selected?.status === 'stale'"
      class="notice"
    >
      Маска изменилась после подготовки. Перед публикацией кадру потребуется проверка.
    </p>
  </article>
</template>
<style scoped>
.frame-choice {
  border: 1px solid var(--line);
  border-radius: 11px;
  background: white;
  overflow: hidden;
}
.summary {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 12px;
}
.thumb {
  position: relative;
  padding: 0;
  overflow: hidden;
  width: 58px;
  height: 58px;
  object-fit: contain;
  background: #f2eff5;
  border-radius: 6px;
  flex: none;
}
.thumb img,
.large-preview {
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.thumb svg.lucide {
  background: #30243cba;
  color: white;
  position: absolute;
  right: 2px;
  bottom: 2px;
  border-radius: 3px;
  padding: 1px;
}
.large-preview {
  display: block;
  height: min(52dvh, 500px);
  background: #302d34;
}
.details,
.tile-copy {
  display: grid;
  gap: 3px;
  min-width: 0;
}
.details {
  flex: 1;
  font-size: 0.86rem;
}
.details strong {
  overflow-wrap: anywhere;
}
.details span,
.details small,
.tile-copy span,
.tile-copy small {
  color: var(--muted);
  font-size: 0.77rem;
}
.details small {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.variants-button {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: #684488;
  font-size: 0.8rem;
  padding: 6px;
  border-radius: 5px;
}
.variants-button:hover {
  background: #f4eef9;
}
.turned {
  transform: rotate(180deg);
}
.choice-panel {
  padding: 10px 12px;
  background: #faf9fb;
  border-top: 1px solid var(--line);
}
.variants {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(150px, 100%), 1fr));
  gap: 8px;
}
.tile {
  position: relative;
  min-width: 0;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: white;
}
.tile.chosen {
  border-color: var(--violet);
  box-shadow: 0 0 0 1px var(--violet);
}
.pick {
  display: block;
  width: 100%;
  text-align: left;
  padding: 0;
  overflow: hidden;
  border-radius: 7px;
}
.pick:disabled {
  cursor: default;
}
.pick img,
.pick .crop-image {
  display: block;
  width: 100%;
  height: 125px;
  object-fit: contain;
  background: #eae7ed;
}
.tile-copy {
  padding: 7px 8px;
  line-height: 1.35;
  font-size: 0.79rem;
}
.check,
.remove {
  position: absolute;
  top: 6px;
  border-radius: 5px;
}
.check {
  left: 6px;
  background: #603a85;
  color: white;
  padding: 2px;
}
.remove {
  right: 6px;
  display: grid;
  place-items: center;
  width: 29px;
  height: 29px;
  background: #fffc;
  color: #683c42;
}
.remove:hover,
.remove[aria-expanded='true'] {
  background: white;
  color: #a52d41;
}
.caption {
  font-size: 0.84rem;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  margin: 12px 0 0;
}
.caption strong {
  display: block;
  margin-bottom: 3px;
}
.accept,
.notice {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 6px 12px 12px;
  font-size: 0.84rem;
}
.mask-status {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 0;
  color: #30624d;
  font-size: 0.85rem;
}
.notice {
  color: #865327;
}
.crop-notice {
  flex-wrap: wrap;
}
.crop-notice button,
.crop-notice a {
  color: #684488;
  text-decoration: underline;
}
@media (max-width: 500px) {
  .summary {
    gap: 7px;
    padding: 8px;
  }
  .thumb {
    width: 44px;
    height: 48px;
  }
  .variants {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .variants-button {
    font-size: 0.74rem;
  }
}
</style>
