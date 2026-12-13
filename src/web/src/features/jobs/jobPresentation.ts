import { stageNames } from '../library/api/collectionAnalysis';
import { ended, type Job } from './stores/jobFeed';

const stages: Record<string, string> = {
  ...stageNames,
  normalize: 'Нормализация изображения',
  thumbnail: 'Создание миниатюры',
  transform: 'Подготовка кадра',
  yoloe_mask: 'Автомаска персонажа',
  lm_caption: 'Создание подписи',
  lm_check: 'Проверка подключения к LM Studio',
  lm_vision: 'Проверка распознавания изображений',
  comfy_generate: 'Обработка в ComfyUI',
  comfy_recover: 'Восстановление запуска ComfyUI',
};

export function stageLabel(stage: string, job: Job) {
  if (stage === 'comfy_generate') {
    if (job.generation_kind === 'canvas') {
      return 'Дорисовка фона';
    }
    if (job.generation_kind === 'scene_removal') {
      return 'Удаление персонажа';
    }
  }
  return stages[stage];
}

export function jobTitle(job: Job) {
  const keys = Object.keys(job.stages);
  if (keys.length === 1) {
    return stageLabel(keys[0], job) ?? 'Обработка файлов';
  }
  if (
    keys.includes('normalize') &&
    keys.every((key) => key === 'normalize' || key === 'thumbnail')
  ) {
    return 'Подготовка исходников';
  }
  if (keys.length && keys.every((key) => key.startsWith('cv_'))) {
    return 'Анализ кадров';
  }
  return 'Обработка файлов';
}

const statuses: Record<string, string> = {
  queued: 'В очереди',
  running: 'Выполняется',
  publishing: 'Сохранение',
  waiting_resource: 'Ожидание ресурса',
  retry_wait: 'Ожидание повтора',
  paused: 'Пауза',
  pause_requested: 'Приостанавливается',
  cancel_requested: 'Отменяется',
  cancelled: 'Отменено',
  completed: 'Готово',
  completed_with_errors: 'Готово с ошибками',
  failed: 'Ошибка',
  succeeded: 'Готово',
  skipped: 'Пропущено',
};
export const statusLabel = (state: string) => statuses[state] ?? state;
export const hasErrors = (job: Job) =>
  job.status === 'failed' || job.status === 'completed_with_errors' || (job.counts.failed ?? 0) > 0;
export function jobState(job: Job) {
  return !ended(job.status) && ['pause_requested', 'cancel_requested'].includes(job.control)
    ? job.control
    : job.status;
}

const dateFormat = new Intl.DateTimeFormat('ru-RU', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
});
const timeFormat = new Intl.DateTimeFormat('ru-RU', { hour: '2-digit', minute: '2-digit' });
export function updatedTime(iso: string) {
  const date = new Date(iso);
  return [dateFormat.format(date), timeFormat.format(date)].join(' · ');
}
