import { ref } from 'vue';

export function useFrameVisibility(key: 'frame-mask-visible' | 'frame-guide', asset: string) {
  const visible = ref(
    (localStorage.getItem(key) ?? localStorage.getItem(key + ':' + asset)) !== 'off',
  );
  function choose(value: boolean) {
    visible.value = value;
    localStorage.setItem(key, value ? 'on' : 'off');
  }
  return { visible, choose };
}
