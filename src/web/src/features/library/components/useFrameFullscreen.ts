import { computed, nextTick, onMounted, onUnmounted, ref, type Ref } from 'vue';

export function useFrameFullscreen(
  workspace: Ref<HTMLElement | null>,
  dialog: Ref<HTMLDialogElement | null>,
  toggleButton: Ref<HTMLButtonElement | null>,
) {
  const native = ref(false);
  const inDialog = ref(false);
  const pending = ref(false);
  const expanded = computed(() => native.value || inDialog.value);

  function sync() {
    native.value = !!workspace.value && document.fullscreenElement === workspace.value;
  }
  onMounted(() => document.addEventListener('fullscreenchange', sync));
  onUnmounted(() => document.removeEventListener('fullscreenchange', sync));

  async function closeDialog() {
    inDialog.value = false;
    await nextTick();
    toggleButton.value?.focus({ preventScroll: true });
  }
  async function toggle() {
    const target = workspace.value;
    if (!target || pending.value) {
      return;
    }
    pending.value = true;
    try {
      if (inDialog.value) {
        dialog.value?.close();
      } else if (document.fullscreenElement === target) {
        await document.exitFullscreen();
        sync();
      } else {
        if (document.fullscreenEnabled && target.requestFullscreen) {
          try {
            await target.requestFullscreen();
            sync();
            return;
          } catch {
            // Embedded browsers can expose the API but deny the request.
          }
        }
        if (!dialog.value || !target.isConnected) {
          return;
        }
        inDialog.value = true;
        await nextTick();
        dialog.value?.showModal();
        toggleButton.value?.focus({ preventScroll: true });
      }
    } finally {
      pending.value = false;
    }
  }
  return { expanded, inDialog, pending, toggle, closeDialog };
}
