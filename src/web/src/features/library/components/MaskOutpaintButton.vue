<script setup lang="ts">
import { notify } from '../../../shared/ui/toasts';
import { Check, Clock3, CircleAlert, LoaderCircle, Minus, WandSparkles, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, useTemplateRef, watch } from 'vue';
import { needsOutpaint } from './cropFrame';
import { outpaintStatus } from './outpaintStatus';
import MaskOptionButton from './MaskOptionButton.vue';
import { useMaskCropTools } from './maskCropTools';

const props = defineProps<{
  active?: boolean;
  flushMask: () => Promise<boolean>;
  start: () => Promise<void> | undefined;
}>();
const { crop, outpaintDialog, outpaintState, persistence, blockedSides, cropIssue } =
  useMaskCropTools();
const dialog = useTemplateRef('dialog');
const opening = ref(false);
const outside = computed(() => !!crop.value && needsOutpaint(crop.value.source, crop.value.rect));
const status = computed(() => (outpaintState.value ? outpaintStatus(outpaintState.value) : null));
const badges = {
  queued: Clock3,
  working: LoaderCircle,
  ready: Check,
  attention: CircleAlert,
  stopped: Minus,
};
const hint = computed(() =>
  status.value
    ? status.value.label + '. Откройте окно, чтобы посмотреть ход дорисовки или результат.'
    : blockedSides.value
      ? 'Маска с защитным запасом доходит до края ' +
        blockedSides.value +
        '. Откройте окно, чтобы проверить положение рамки.'
      : outside.value
        ? 'ComfyUI заполнит пустую область внутри рамки и сохранит исходные пиксели. Здесь можно проверить результат и принять его для набора.'
        : 'Вытяните рамку за любой край изображения. Тогда ComfyUI сможет дорисовать фон в пустой области внутри рамки.',
);

async function open() {
  if ((!outside.value && !status.value) || opening.value || dialog.value?.open) {
    return;
  }
  opening.value = true;
  const frame = crop.value;
  try {
    const [maskSaved, cropSaved] = await Promise.all([props.flushMask(), persistence.flush()]);
    if (
      !maskSaved ||
      !cropSaved ||
      props.active === false ||
      frame !== crop.value ||
      !dialog.value
    ) {
      return;
    }
    outpaintDialog.value = dialog.value;
    dialog.value.showModal();
    await nextTick();
    if (!status.value && cropIssue.value) {
      notify(cropIssue.value.text);
    }
    await props.start();
  } finally {
    opening.value = false;
  }
}
function release() {
  if (outpaintDialog.value === dialog.value) {
    outpaintDialog.value = null;
  }
}
watch(
  () => props.active,
  (active) => {
    if (active === false) {
      dialog.value?.close();
    }
  },
);
onBeforeUnmount(release);
</script>
<template>
  <MaskOptionButton
    :icon="WandSparkles"
    label="Дорисовать фон"
    :hint="hint"
    :unavailable="(!outside && !status) || opening"
    aria-haspopup="dialog"
    @click="open"
  >
    <template #badge>
      <span
        v-if="status"
        class="run-badge"
        :data-phase="status.phase"
        aria-hidden="true"
      >
        <component
          :is="badges[status.phase]"
          :size="12"
          :stroke-width="2.7"
        />
      </span>
    </template>
  </MaskOptionButton>
  <span
    class="sr-only"
    role="status"
    >{{ status?.label }}</span
  >
  <dialog
    ref="dialog"
    aria-label="Дорисовка фона"
    class="outpaint-dialog"
    @close="release"
    @cancel.stop
    @keydown.stop
  >
    <header class="dialog-heading">
      <span class="dialog-icon"
        ><WandSparkles
          :size="19"
          aria-hidden="true"
      /></span>
      <div>
        <h2>Дорисовка фона</h2>
        <small
          >ComfyUI<span
            v-if="crop"
            title="Размер текущей рамки"
          >
            · {{ crop.target.join(' × ') }} пикс.</span
          ></small
        >
      </div>
      <button
        type="button"
        class="dialog-close"
        aria-label="Закрыть дорисовку"
        @click="dialog?.close()"
        autofocus
      >
        <X
          :size="18"
          aria-hidden="true"
        />
      </button>
    </header>
  </dialog>
</template>
<style scoped>
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
.run-badge {
  position: absolute;
  top: -4px;
  right: -4px;
  display: grid;
  place-items: center;
  width: 16px;
  height: 16px;
  border: 1px solid #302c38;
  border-radius: 50%;
  background: #e6deeb;
  color: #463c50;
  pointer-events: none;
}
.run-badge[data-phase='queued'] {
  background: #ffdf97;
  color: #62400a;
}
.run-badge[data-phase='working'] {
  background: #daccff;
  color: #513482;
}
.run-badge[data-phase='ready'] {
  background: #a7ebc7;
  color: #17593c;
}
.run-badge[data-phase='attention'] {
  background: #ffcab5;
  color: #762f1a;
}
@media (prefers-reduced-motion: no-preference) {
  .run-badge[data-phase='working'] svg {
    animation: outpaint-spin 1.4s linear infinite;
  }
  @keyframes outpaint-spin {
    to {
      transform: rotate(360deg);
    }
  }
}
.outpaint-dialog {
  box-sizing: border-box;
  width: min(480px, calc(100% - 24px));
  max-height: calc(100dvh - 32px);
  margin: auto;
  padding: 0;
  border: 1px solid var(--line);
  border-radius: 17px;
  overflow: auto;
  overscroll-behavior: contain;
  background: white;
  color: var(--ink);
  box-shadow:
    0 24px 80px #18121f48,
    0 4px 16px #21132e20;
  font-size: 0.875rem;
  line-height: 1.45;
}
.outpaint-dialog::backdrop {
  background: #201c2a99;
}
.dialog-heading {
  position: sticky;
  top: 0;
  z-index: 1;
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  gap: 11px;
  padding: 15px 19px;
  background: linear-gradient(110deg, #f8f3fc, #fff 80%);
  border-bottom: 1px solid var(--line);
}
.dialog-icon,
.dialog-close {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 9px;
}
.dialog-icon {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  color: #fff;
  background: linear-gradient(140deg, #9068b8, #68438d);
  box-shadow:
    inset 0 1px 0 #ffffff45,
    0 2px 6px #57376925;
}
.dialog-heading h2 {
  margin: 0;
  font-size: 1.1rem;
  letter-spacing: -0.015em;
  line-height: 1.3;
}
.dialog-heading small,
.dialog-close {
  color: var(--muted);
}
.dialog-close:hover,
.dialog-close:focus-visible {
  background: #eee9f4;
}
</style>
