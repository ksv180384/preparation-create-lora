import type { FrameCrop } from '../components/cropFrame';
import { apiFetch } from '../../../shared/api/apiFetch';
export type DraftPreparation = {
  draft_id: string;
  item_id: string;
  name: string;
  profile_id: string;
  remaining: string[];
};
export type Asset = {
  id: string;
  original_name: string;
  frame_crop: FrameCrop | null;
  frame_crop_version: number;
  normalized_width: number | null;
  normalized_height: number | null;
  relative_import_path: string;
  version: number;
  width: number;
  height: number;
  byte_size: number;
  thumbnail_id: string | null;
  normalized_id: string | null;
  processing: string;
  draft_preparation: DraftPreparation[];
  warning: string | null;
  base_caption_locked: boolean;
};
export type Filters = {
  state?: string;
  q: string;
  sort: string;
  processing: string;
  caption: string;
};
export type ImagePage = {
  data: Asset[];
  meta: { next_cursor: string | null; total: number; name: string };
};
export async function listImages(
  collection: string,
  filters: Filters,
  cursor?: string,
): Promise<ImagePage> {
  const params = new URLSearchParams(Object.entries(filters).filter(([, v]) => v));
  if (cursor) {
    params.set('cursor', cursor);
  }
  const response = await apiFetch(`/api/collections/${collection}/images?${params}`);
  if (!response.ok) {
    throw new Error((await response.json()).error.message_ru);
  }
  return response.json();
}
export const processingLabels: Record<string, string> = {
  queued: 'В очереди',
  processing: 'Обработка',
  failed: 'Ошибка обработки',
  ready: 'Готово',
};
