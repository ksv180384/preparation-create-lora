type Phase = 'queued' | 'working' | 'ready' | 'attention' | 'stopped';
type Status = { label: string; phase: Phase; terminal?: boolean };

const states: Record<string, Status> = {
  queued: { label: 'В очереди', phase: 'queued' },
  submitted: { label: 'В очереди ComfyUI', phase: 'queued' },
  preparing: { label: 'Подготовка холста', phase: 'working' },
  submitting: { label: 'Отправка в ComfyUI', phase: 'working' },
  running: { label: 'Идёт дорисовка', phase: 'working' },
  fetched: { label: 'Проверка результата', phase: 'working' },
  recovering: { label: 'Восстановление', phase: 'working' },
  cancel_pending: { label: 'Ожидание остановки', phase: 'working' },
  candidate_ready: { label: 'Результат готов', phase: 'ready', terminal: true },
  accepted: { label: 'Принято для набора', phase: 'ready', terminal: true },
  failed: { label: 'Ошибка дорисовки', phase: 'attention', terminal: true },
  external_unknown: { label: 'Нужно сверить с ComfyUI', phase: 'attention' },
  rejected: { label: 'Результат отклонён', phase: 'stopped', terminal: true },
  cancelled: { label: 'Дорисовка отменена', phase: 'stopped', terminal: true },
  discarded: { label: 'Результат устарел', phase: 'stopped', terminal: true },
};

export function outpaintStatus(state: string): Status {
  return states[state] ?? { label: state, phase: 'attention' };
}
