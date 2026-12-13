<script setup lang="ts">
import { onMounted, onUnmounted, shallowRef, watch } from 'vue';
import AppToast from './AppToast.vue';
import { dismissToast, toasts } from './toasts';

const host = shallowRef<Element>(document.body);
function place() {
  const modal =
    document.activeElement?.closest('dialog:modal') ??
    Array.from(document.querySelectorAll('dialog:modal')).at(-1);
  const fullscreen = document.fullscreenElement;
  host.value =
    fullscreen && (!modal || modal.contains(fullscreen)) ? fullscreen : (modal ?? document.body);
}
watch(toasts, place, { flush: 'sync' });
const observer = new MutationObserver(place);
onMounted(() => {
  observer.observe(document.body, { subtree: true, attributes: true, attributeFilter: ['open'] });
  document.addEventListener('fullscreenchange', place);
});
onUnmounted(() => {
  observer.disconnect();
  document.removeEventListener('fullscreenchange', place);
});
</script>
<template>
  <Teleport :to="host">
    <div
      class="toast-stack"
      role="region"
      aria-label="Уведомления"
    >
      <div
        id="live-toasts"
        class="live-toasts"
      />
      <AppToast
        v-for="toast in toasts"
        :key="toast.id"
        :text="toast.text"
        :kind="toast.kind"
        @dismiss="dismissToast(toast.id)"
      />
    </div>
  </Teleport>
</template>
<style scoped>
.live-toasts {
  display: contents;
}
.toast-stack:has(> .live-toasts:only-child:empty) {
  display: none;
}
.toast-stack {
  position: fixed;
  inset: auto max(16px, env(safe-area-inset-right)) max(16px, env(safe-area-inset-bottom)) auto;
  width: min(390px, calc(100vw - 32px));
  display: grid;
  gap: 8px;
  z-index: 10000;
  pointer-events: none;
}
</style>
