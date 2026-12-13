import { apiFetch } from '../../../shared/api/apiFetch';
import { writeProtection, type MaskSnapshot } from './protection';
import { openSession } from '../../../shared/api/session';

export type Figure = { box: [number, number, number, number]; confidence: number };
export type FrameDetectionState = {
  status: string;
  available: boolean;
  version: number;
  analysis_key: string;
  boxes: Figure[];
};
export type MaskProposal = { artifact: string; confidence: number; model_version: string };
export const searchProgress: Record<string, string> = {
  queued: 'Кадр в очереди на поиск персонажа.',
  running: 'YOLOE ищет персонажей на кадре…',
  waiting_resource: 'Поиск ожидает свободного обработчика.',
  publishing: 'Сохраняем результат поиска…',
  retry_wait: 'Обработчик ожидает повторной попытки.',
  paused: 'Поиск на паузе. Его можно возобновить в центре задач.',
};
export async function detectFrame(
  asset: string,
  start: boolean,
  signal?: AbortSignal,
): Promise<FrameDetectionState> {
  await openSession();
  const response = await apiFetch(`/api/images/${asset}/analysis/yoloe`, {
    method: start ? 'POST' : 'GET',
    signal,
  });
  if (!response.ok) {
    throw new Error(
      response.status === 503
        ? 'Обработчик YOLOE недоступен.'
        : 'Не удалось получить результаты поиска персонажа.',
    );
  }
  return (await response.json()).data;
}

export async function waitForUpdate(signal: AbortSignal) {
  signal.throwIfAborted();
  await new Promise<void>((resolve, reject) => {
    const timer = setTimeout(() => {
      signal.removeEventListener('abort', stop);
      resolve();
    }, 2000);
    function stop() {
      clearTimeout(timer);
      reject(signal.reason);
    }
    signal.addEventListener('abort', stop, { once: true });
  });
}

export async function prepareMask(
  asset: string,
  key: string,
  instance: number,
  signal: AbortSignal,
  progress: (message: string) => void,
): Promise<MaskProposal> {
  async function request(): Promise<
    ({ status: 'ready' } & MaskProposal) | { status: 'pending'; job_id: string }
  > {
    const response = await apiFetch(`/api/images/${asset}/analysis/yoloe-mask`, {
      method: 'POST',
      signal,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ analysis_key: key, instance }),
    });
    if (!response.ok) {
      throw new Error(
        response.status === 503 ? 'Обработчик YOLOE недоступен.' : 'Не удалось подготовить маску.',
      );
    }
    return response.json();
  }
  let result = await request();
  while (result.status === 'pending') {
    progress('Маска в очереди. Ожидаем обработчик.');
    const jobId = result.job_id;
    for (;;) {
      await waitForUpdate(signal);
      const response = await apiFetch(`/api/jobs/${jobId}`, { signal });
      if (!response.ok) {
        throw new Error('Не удалось проверить задание маски.');
      }
      const { data } = await response.json();
      if (data.terminal_items >= data.total_items) {
        if (!data.counts.succeeded) {
          throw new Error(
            Object.values<string>(data.error_messages ?? {})[0] ??
              'Не удалось выделить силуэт. Повторите попытку или нарисуйте маску кистью.',
          );
        }
        break;
      }
      progress(
        data.status === 'paused'
          ? 'Подготовка маски на паузе.'
          : data.counts.running
            ? 'YOLOE выделяет силуэт…'
            : 'Маска в очереди. Ожидаем обработчик.',
      );
    }
    result = await request();
  }
  return result;
}

export async function maskFile(proposal: MaskProposal, signal: AbortSignal) {
  const response = await apiFetch(`/api/media/${proposal.artifact}`, { signal });
  if (!response.ok) {
    throw new Error('Не удалось загрузить PNG маски.');
  }
  return response.blob();
}

export async function saveMaskProposal(
  asset: string,
  proposal: MaskProposal,
  file: Blob,
  base: MaskSnapshot,
  margin: number,
) {
  const form = new FormData();
  form.set('mask', file, 'yoloe-mask.png');
  form.set('model', 'YOLOE-26m-seg');
  form.set('model_version', proposal.model_version);
  form.set('confidence', String(proposal.confidence));
  form.set('margin', String(margin));
  const saved = await writeProtection(asset, form, base);
  if (!saved.mask) {
    throw new Error('Сервер не вернул сохранённую маску.');
  }
  return { mask: saved.mask, version: saved.version };
}
