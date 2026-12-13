import { watch } from 'vue';

export function useOutpaintRefresh(pending: () => boolean, refresh: () => void) {
  watch(
    pending,
    (active, _, onCleanup) => {
      if (active) {
        const timer = setInterval(() => {
          if (!document.hidden) {
            refresh();
          }
        }, 5000);
        onCleanup(() => clearInterval(timer));
      }
    },
    { immediate: true },
  );
}
