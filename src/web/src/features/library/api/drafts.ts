import type { PreparationProfile } from './preparationProfiles';

export type DraftListEntry = {
  id: string;
  name: string;
  profile_id: string;
  items_count: number;
  cover_thumbnail_id: string | null;
  updated_at: string | null;
};
export type DraftFrame = {
  id: string;
  asset_id: string;
  name: string;
  version: number;
  thumbnail_id: string | null;
  normalized_id: string | null;
  artifact_id: string | null;
  active_caption_id: string | null;
  caption_review_state: string;
  transform_spec: { crop: number[] | null; max_edge: number | null } | null;
  included: boolean;
  pinned: boolean;
  remaining: string[];
  technical_block: string | null;
  block_message?: string | null;
};
export type DraftDetail = Omit<DraftListEntry, 'items_count' | 'cover_thumbnail_id'> & {
  version: number;
  trigger: string | null;
  settings_snapshot?: {
    trainer_profile?: PreparationProfile;
    preparation_profile?: PreparationProfile;
  };
  items: DraftFrame[];
};
export type FrameDestination = Pick<
  DraftListEntry,
  'id' | 'name' | 'profile_id' | 'items_count'
> & {
  items: (Pick<DraftFrame, 'id' | 'version' | 'included' | 'artifact_id' | 'transform_spec'> & {
    caption: string | null;
  })[];
};
export function frameStatus(frame: DraftFrame) {
  return frame.remaining.length ? 'pending' : 'ready';
}
