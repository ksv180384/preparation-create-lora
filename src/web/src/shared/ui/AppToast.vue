<script setup lang="ts">
import { onMounted, onUnmounted, reactive } from 'vue';
import { CircleAlert, CircleCheck, Info, LoaderCircle, X } from 'lucide-vue-next';
import type { ToastKind } from './toasts';

const props = defineProps<{ text: string; kind: ToastKind | 'progress'; persistent?: boolean }>();
const emit = defineEmits<{ dismiss: [] }>();
const icons = { info: Info, success: CircleCheck, error: CircleAlert, progress: LoaderCircle };
let timer: ReturnType<typeof setTimeout>;
const paused = reactive({ hover: false, focus: false });
function pause(reason: keyof typeof paused, value: boolean) {
  paused[reason] = value;
  schedule();
}
function schedule() {
  clearTimeout(timer);
  if (!props.persistent && !paused.hover && !paused.focus) {
    timer = setTimeout(() => emit('dismiss'), props.kind === 'error' ? 10000 : 6500);
  }
}
onMounted(schedule);
onUnmounted(() => clearTimeout(timer));
</script>
<template>
  <div
    class="toast"
    :class="[kind, { persistent }]"
    @mouseenter="pause('hover', true)"
    @mouseleave="pause('hover', false)"
    @focusin="pause('focus', true)"
    @focusout="pause('focus', false)"
  >
    <component
      :is="icons[kind]"
      class="icon"
      :size="19"
      aria-hidden="true"
    />
    <span :role="kind === 'error' ? 'alert' : 'status'">{{ text }}</span>
    <button
      v-if="!persistent"
      class="dismiss"
      type="button"
      aria-label="Закрыть уведомление"
      @click="emit('dismiss')"
    >
      <X
        :size="16"
        aria-hidden="true"
      />
    </button>
    <div
      v-if="$slots.actions"
      class="toast-actions"
    >
      <slot name="actions" />
    </div>
  </div>
</template>
<style scoped>
.toast {
  --accent: #7957a0;
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: start;
  gap: 10px;
  padding: 12px 10px 12px 14px;
  border: 1px solid #ddd6e6;
  border-radius: 12px;
  background: #fff;
  color: #312a39;
  box-shadow: 0 5px 24px #23152f26;
  font:
    500 0.88rem/1.45 system-ui,
    sans-serif;
  text-align: left;
  pointer-events: auto;
  animation: toast-enter 0.15s ease-out;
}
.persistent {
  grid-template-columns: auto 1fr;
}
.toast-actions {
  grid-column: 2 / -1;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  max-height: min(32dvh, 12rem);
  overflow-y: auto;
}
.toast-actions :slotted(button) {
  font: inherit;
  padding: 4px 10px;
}
.progress .icon {
  animation: spin 1.1s linear infinite;
}
@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
.error {
  --accent: #ab4438;
}
.success {
  --accent: #277058;
}
.icon {
  margin-top: 1px;
  color: var(--accent);
}
.dismiss {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  margin-top: -3px;
  border: 0;
  border-radius: 6px;
  background: transparent;
  color: #63576d;
  cursor: pointer;
}
.dismiss:hover,
.dismiss:focus-visible {
  background: #f2eef6;
  color: #38273f;
}
@keyframes toast-enter {
  from {
    opacity: 0;
    transform: translateY(5px);
  }
}
@media (prefers-reduced-motion: reduce) {
  .toast,
  .progress .icon {
    animation: none;
  }
}
</style>
