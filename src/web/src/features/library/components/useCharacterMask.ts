import { notify } from '../../../shared/ui/toasts';
import { onScopeDispose, ref, shallowRef } from 'vue';
import {
  detectFrame,
  prepareMask,
  searchProgress,
  waitForUpdate,
  type FrameDetectionState,
  type MaskProposal,
} from '../api/yoloe';

export function useCharacterMask(
  asset: string,
  hasMask: () => boolean,
  install: (mask: MaskProposal, signal: AbortSignal) => Promise<void>,
  onDetected: (count: number) => void,
) {
  const phase = ref<'idle' | 'search' | 'choose' | 'segment' | 'replace' | 'apply'>('idle');
  const message = ref('');
  const detection = shallowRef<FrameDetectionState>();
  let candidate: MaskProposal | undefined;
  let controller: AbortController | undefined;

  function dismiss() {
    controller?.abort();
    controller = undefined;
    candidate = undefined;
    detection.value = undefined;
    message.value = '';
    phase.value = 'idle';
  }
  onScopeDispose(dismiss);
  function failed(error: unknown, signal: AbortSignal) {
    if (!signal.aborted) {
      dismiss();
      notify(error instanceof Error ? error.message : 'Не удалось получить маску.', 'error');
    }
  }
  async function apply() {
    if (!candidate || !controller || phase.value === 'apply') {
      return;
    }
    const signal = controller.signal;
    phase.value = 'apply';
    message.value = 'Накладываем маску на кадр…';
    try {
      await install(candidate, signal);
      if (!signal.aborted) {
        dismiss();
        notify(
          'Маска готова. Проверьте силуэт и при необходимости поправьте его кистью или ластиком.',
          'success',
        );
      }
    } catch (e) {
      failed(e, signal);
    }
  }
  async function choose(index: number) {
    if (phase.value !== 'choose' || !detection.value?.boxes[index] || !controller) {
      return;
    }
    const signal = controller.signal;
    phase.value = 'segment';
    message.value = 'Готовим маску персонажа…';
    try {
      const result = await prepareMask(
        asset,
        detection.value.analysis_key,
        index,
        signal,
        (value) => {
          if (!signal.aborted) {
            message.value = value;
          }
        },
      );
      signal.throwIfAborted();
      candidate = result;
      if (hasMask()) {
        phase.value = 'replace';
        message.value = 'Автомаска готова. Заменить текущую маску персонажа?';
      } else {
        await apply();
      }
    } catch (e) {
      failed(e, signal);
    }
  }
  async function start() {
    if (phase.value !== 'idle') {
      return;
    }
    dismiss();
    controller = new AbortController();
    const signal = controller.signal;
    phase.value = 'search';
    message.value = 'Проверяем результаты поиска…';
    try {
      let state = await detectFrame(asset, false, signal);
      if (state.status !== 'succeeded' && !searchProgress[state.status]) {
        if (!state.available) {
          throw new Error(
            'Обработчик YOLOE недоступен. Попробуйте позже или нарисуйте маску кистью.',
          );
        }
        state = await detectFrame(asset, true, signal);
      }
      while (searchProgress[state.status]) {
        signal.throwIfAborted();
        message.value =
          searchProgress[state.status] + (state.available ? '' : ' Обработчик YOLOE недоступен.');
        await waitForUpdate(signal);
        state = await detectFrame(asset, false, signal);
      }
      signal.throwIfAborted();
      if (state.status !== 'succeeded') {
        throw new Error(
          state.status === 'cancelled'
            ? 'Поиск отменён. Можно запустить его снова.'
            : 'Поиск завершился с ошибкой. Попробуйте ещё раз.',
        );
      }
      onDetected(state.boxes.length);
      if (!state.boxes.length) {
        dismiss();
        notify('YOLOE не нашёл персонажа. Можно обозначить силуэт кистью.');
        return;
      }
      detection.value = state;
      phase.value = 'choose';
      if (state.boxes.length === 1) {
        await choose(0);
      } else {
        message.value = 'Выберите персонажа на изображении или по номеру.';
      }
    } catch (e) {
      failed(e, signal);
    }
  }
  return { phase, detection, message, start, choose, apply, dismiss };
}
