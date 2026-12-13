<script setup lang="ts">
import { computed, ref, type Component } from 'vue';
import { ArrowUpRight, Crop, Focus, FolderOpen, ScanFace, ShieldCheck } from 'lucide-vue-next';
import FrameCropOverlay from './FrameCropOverlay.vue';
import FrameMaskOverlay from './FrameMaskOverlay.vue';
import OutpaintEdgeHelp from './OutpaintEdgeHelp.vue';
import { framePlacement, type FrameCrop } from './cropFrame';
import { useMaskCropTools } from './maskCropTools';

const props = defineProps<{
  asset: string;
  normalized: string;
  frame: FrameCrop;
  revision: string | null;
  issue: { title: string; text: string } | null;
  review: string | null;
  dirty: boolean;
  hasDestination: boolean;
  approveMask: () => Promise<boolean | undefined> | undefined;
  fitMargin: () => Promise<void>;
}>();
const emit = defineEmits<{ crop: []; mask: [] }>();
const { cropIssue, fittingMargin, edgeConflict, protection } = useMaskCropTools();
const saving = ref<'approve' | 'margin' | null>(null);
const error = ref('');
type PreparationMessage = {
  title: string;
  text: string;
  icon: Component;
  action?: 'crop' | 'mask' | 'approve' | 'margin';
  label?: string;
};
const info = computed<PreparationMessage>(() => {
  if (saving.value === 'margin') {
    return {
      title: 'Сохраняем защитный запас…',
      text: 'Обновляем параметры кадра для дорисовки.',
      icon: ShieldCheck,
    };
  }
  if (props.issue && !(cropIssue.value?.kind === 'margin' && fittingMargin.value !== null)) {
    return { ...props.issue, icon: Crop, action: 'crop', label: 'Исправить рамку' };
  }
  if (!props.review || (props.dirty && !saving.value)) {
    return {
      title: props.dirty ? 'Сохраните правки маски' : 'Обозначьте персонажа',
      text: props.dirty
        ? 'Проверьте сохранение последних штрихов в редакторе маски.'
        : 'Выделите силуэт кистью или используйте автомаску.',
      icon: ScanFace,
      action: 'mask',
      label: 'Открыть маску',
    };
  }
  if (props.review !== 'confirmed') {
    return {
      title: 'Проверьте маску',
      text: 'Убедитесь, что маска покрывает весь видимый силуэт.',
      icon: ShieldCheck,
      action: 'approve',
      label: saving.value ? 'Подтверждаем…' : 'Подтвердить маску',
    };
  }
  if (cropIssue.value?.kind === 'margin' && fittingMargin.value !== null) {
    const pixels = Math.ceil(fittingMargin.value * Math.min(...props.frame.source));
    return {
      ...cropIssue.value,
      text: cropIssue.value.text + ' Можно уменьшить запас для этого исходника.',
      icon: ShieldCheck,
      action: 'margin',
      label: pixels ? 'Уменьшить запас до ' + pixels + ' пикс.' : 'Убрать защитный запас',
    };
  }
  if (!props.hasDestination) {
    return {
      title: 'Выберите набор',
      text: 'Укажите черновик внизу окна, чтобы подготовить кадр.',
      icon: FolderOpen,
    };
  }
  const percent = (framePlacement(props.frame).generated * 100).toLocaleString('ru', {
    maximumFractionDigits: 1,
  });
  return {
    title: 'Область дорисовки',
    text: 'Новый фон займёт ' + percent + '% кадра. Пиксели исходника останутся на месте.',
    icon: Focus,
  };
});
async function act() {
  error.value = '';
  if (info.value.action === 'crop') {
    emit('crop');
  } else if (info.value.action === 'mask') {
    emit('mask');
  } else if ((info.value.action === 'approve' || info.value.action === 'margin') && !saving.value) {
    saving.value = info.value.action;
    try {
      if (saving.value === 'margin') {
        await props.fitMargin();
      } else if (!(await props.approveMask())) {
        throw new Error('Не удалось подтвердить маску. Проверьте её в редакторе.');
      }
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Не удалось сохранить маску.';
    } finally {
      saving.value = null;
    }
  }
}
</script>
<template>
  <OutpaintEdgeHelp
    v-if="edgeConflict && !cropIssue"
    :frame="frame"
  />
  <div
    v-else
    class="preparation"
  >
    <figure>
      <div
        class="frame-miniature"
        role="img"
        aria-label="Исходник с текущей рамкой обрезки и защитной маской"
      >
        <FrameCropOverlay
          :source="frame.source"
          :rect="frame.rect"
          :thumbnail="'/api/media/' + normalized"
        >
          <FrameMaskOverlay
            v-if="revision"
            :asset="asset"
            :revision="revision"
            :source="frame.source"
            color="#b981ff"
          />
          <rect
            v-if="revision && protection"
            :x="protection[0]"
            :y="protection[1]"
            :width="protection[2] - protection[0]"
            :height="protection[3] - protection[1]"
            fill="none"
            stroke="#d7aaff"
            stroke-width="1"
            stroke-dasharray="3 2"
            vector-effect="non-scaling-stroke"
          />
        </FrameCropOverlay>
      </div>
      <figcaption>
        <span class="frame-key">Рамка</span
        ><span
          v-if="revision"
          class="mask-key"
          >Маска</span
        ><span
          v-if="revision && protection"
          class="margin-key"
          >Запас</span
        >
      </figcaption>
    </figure>
    <div class="task">
      <h3>
        <component
          :is="info.icon"
          :size="17"
          aria-hidden="true"
        />{{ info.title }}
      </h3>
      <p>{{ info.text }}</p>
      <div
        v-if="info.action"
        class="actions"
      >
        <button
          type="button"
          class="primary"
          :disabled="!!saving"
          @click="act"
        >
          {{ info.label }}
          <ArrowUpRight
            v-if="info.action === 'crop' || info.action === 'mask'"
            :size="14"
            aria-hidden="true"
          />
        </button>
        <button
          v-if="info.action === 'approve' || info.action === 'margin'"
          class="text-btn"
          type="button"
          :disabled="!!saving"
          @click="info.action === 'margin' ? emit('crop') : emit('mask')"
        >
          {{ info.action === 'margin' ? 'Изменить рамку' : 'К маске' }}
        </button>
      </div>
      <p
        v-if="error"
        role="alert"
      >
        {{ error }}
      </p>
    </div>
  </div>
</template>
<style scoped>
.preparation {
  display: grid;
  grid-template-columns: minmax(100px, 30%) minmax(0, 1fr);
  align-items: center;
  gap: 18px;
}
figure {
  margin: 0;
  min-width: 0;
}
.frame-miniature {
  position: relative;
  height: 112px;
  overflow: hidden;
  isolation: isolate;
  border-radius: 9px;
  background-color: #312d39;
  background-image:
    linear-gradient(45deg, #393440 25%, transparent 25%, transparent 75%, #393440 75%),
    linear-gradient(45deg, #393440 25%, transparent 25%, transparent 75%, #393440 75%);
  background-size: 12px 12px;
  background-position:
    0 0,
    6px 6px;
}
.frame-miniature :deep(svg.crop-guide) {
  inset: 7px;
  width: calc(100% - 14px);
  height: calc(100% - 14px);
}
figcaption {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 3px 9px;
  margin-top: 6px;
  color: var(--muted);
  font-size: 0.68rem;
}
figcaption span {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}
figcaption span::before {
  content: '';
  width: 8px;
  height: 8px;
  box-sizing: border-box;
  border-radius: 2px;
}
.frame-key::before {
  border: 1.5px solid #af7821;
  background: #fff2d5;
}
.margin-key::before {
  border: 1px dashed #8756a8;
}
.mask-key::before {
  background: #bb8add;
}
.task h3 {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  color: var(--ink);
  font-size: 0.99rem;
  line-height: 1.3;
}
.task h3 svg {
  color: #75548e;
  flex: none;
}
.task p {
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 0.85rem;
  line-height: 1.48;
}
.task [role='alert'] {
  color: #96432d;
}
.actions {
  display: flex;
  align-items: center;
  gap: 6px 12px;
  flex-wrap: wrap;
  margin-top: 12px;
}
.actions button {
  font-size: 0.82rem;
}
.actions .primary {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  min-height: 33px;
  padding: 5px 12px;
  border-radius: 8px;
}
@media (max-width: 380px) {
  .preparation {
    grid-template-columns: minmax(75px, 25%) minmax(0, 1fr);
    gap: 12px;
  }
  .frame-miniature {
    height: 95px;
  }
}
</style>
