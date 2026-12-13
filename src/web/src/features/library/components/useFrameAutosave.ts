import { computed, onBeforeUnmount, ref } from 'vue';

// Each write captures its own snapshot. Edits made during the request are sent afterwards.
export function useFrameAutosave(write: () => Promise<void>, onError?: (message: string) => void) {
  const changed = ref(0);
  const saved = ref(0);
  const error = ref('');
  const pending = computed(() => changed.value !== saved.value);
  let timer: ReturnType<typeof setTimeout>;
  let running: Promise<boolean> | undefined;
  async function drain() {
    try {
      while (pending.value) {
        const generation = changed.value;
        await write();
        saved.value = generation;
      }
      error.value = '';
      return true;
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Не удалось сохранить изменения.';
      onError?.(error.value);
      return false;
    }
  }
  function flush() {
    clearTimeout(timer);
    running ??= drain().finally(() => {
      running = undefined;
    });
    return running;
  }
  function schedule() {
    changed.value++;
    clearTimeout(timer);
    timer = setTimeout(flush, 550);
  }
  function beforeUnload(event: BeforeUnloadEvent) {
    if (pending.value) {
      event.preventDefault();
    }
  }
  window.addEventListener('beforeunload', beforeUnload);
  onBeforeUnmount(() => {
    clearTimeout(timer);
    window.removeEventListener('beforeunload', beforeUnload);
  });
  return { schedule, flush, pending, error };
}
