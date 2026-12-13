import { apiData, createOnce } from '../../../shared/api/apiData';
import { framePlacement, type FrameCrop, type SavedGeometry } from './cropFrame';

export const reasons: Record<string, string> = {
  PROTECTED_CROP: 'Рамка срезает маску или защитный запас. Подвиньте или увеличьте рамку.',
  PROTECTED_EDGE:
    'Маска с защитным запасом касается края, за который выходит рамка. Расширьте кадр с другой стороны.',
  SUBPIXEL_AREA:
    'После уменьшения одна из областей занимает меньше пикселя. Измените рамку или размер результата.',
};
export function outpaintFrameIssue(frame: FrameCrop) {
  const [w, h] = frame.target;
  if (w % 8 || h % 8 || w * h > 1048576) {
    return {
      title: 'Измените размер результата',
      text: 'Для ComfyUI нужны стороны, кратные 8, и площадь до 1 048 576 пикселей. Для квадрата подойдёт 768 × 768.',
    };
  }
  const placement = framePlacement(frame);
  if (placement.retained.includes(0) || placement.generated === 0) {
    return { title: 'Измените область дорисовки', text: reasons.SUBPIXEL_AREA };
  }
  return null;
}
type Destination = { draft: string; item: string; version: number };
type Prepared = {
  draft_id?: string;
  item_id?: string;
  version: number;
  plan: SavedGeometry;
  job_id: string | null;
};

export async function prepareFrame(
  asset: string,
  frame: FrameCrop,
  destination: Destination | undefined,
  sourceVersion: number,
  protectionId: string,
  kind: 'crop_scale' | 'canvas',
  stillCurrent: () => boolean,
  profileId: string,
) {
  const path = destination
    ? 'drafts/' + destination.draft + '/items/' + destination.item + '/geometry-plan'
    : 'images/' + asset + '/geometry-plan';
  const request = {
    ...(!destination ? { profile_id: profileId } : {}),
    targets: [frame.target],
    frame_rect: frame.rect,
    expected_version: destination?.version ?? sourceVersion,
  };
  const preview = await apiData<{
    options: (SavedGeometry & { reason?: string })[];
    review_state: string;
  }>(path, 'POST', request);
  const plan = preview.options.find(
    (option) =>
      option.frame_rect?.every((n, i) => n === frame.rect[i]) &&
      option.canvas.every((n, i) => n === frame.target[i]) &&
      option.protection_revision_id === protectionId,
  );
  if (!stillCurrent() || !plan) {
    throw new Error('Рамка или маска изменилась. Проверьте результат ещё раз.');
  }
  if (preview.review_state !== 'confirmed') {
    throw new Error('Сначала подтвердите маску персонажа.');
  }
  if (plan.kind !== kind) {
    throw new Error(
      reasons[plan.reason ?? ''] ?? 'Эту рамку нельзя применить. Проверьте размер и обрезку.',
    );
  }
  const body = { ...request, key: plan.key, confirmed: true };
  return destination
    ? apiData<Prepared>(path + '/confirm', 'POST', body)
    : createOnce<Prepared>(path + '/confirm', body);
}
