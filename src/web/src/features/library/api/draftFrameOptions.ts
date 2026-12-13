import type { FrameCrop, PixelSize } from '../components/cropFrame';

export type MaskReview = { revision: string; normalized: string; source: PixelSize };

export type FrameVariant = {
  artifact: string;
  name: string | null;
  kind: 'canvas' | 'crop';
  target: [number, number];
  created_at: string;
  caption: string;
  status: 'ready' | 'stale' | 'candidate' | 'rejected' | 'invalid';
  signals: string[];
  source_item_id?: string;
  caption_revision_id?: string;
  profile_id?: string | null;
  matches_workspace?: boolean;
  matches_adjusted_crop?: boolean;
};
export type FrameOptions = {
  id: string;
  name: string;
  thumbnail: string | null;
  caption: string;
  variants: FrameVariant[];
  technical_block?: string | null;
  block_message?: string | null;
  mask_review?: MaskReview | null;
  workspace_crop?: {
    frame: FrameCrop;
    normalized: string;
    key: string | null;
    adjusted: boolean;
    reason: string | null;
  } | null;
};
export function workspaceCrop(asset: FrameOptions) {
  const saved = asset.variants.some(
    (v) =>
      (v.matches_workspace || v.matches_adjusted_crop) && ['ready', 'candidate'].includes(v.status),
  );
  return saved ? null : asset.workspace_crop;
}
export function variantKey(variant: FrameVariant) {
  return variant.source_item_id ?? variant.artifact;
}
export function exactCropChoice(asset: FrameOptions) {
  const crop = asset.workspace_crop;
  if (!crop?.key || crop.adjusted) {
    return null;
  }
  const matches = asset.variants.filter(
    (v) => v.kind === 'crop' && v.matches_workspace && v.status === 'ready',
  );
  const saved = matches.find((v) => v.caption.trim()) ?? matches[0];
  return saved ? variantKey(saved) : (workspaceCrop(asset)?.key ?? null);
}
export function defaultVariant(options: FrameOptions) {
  const crop = workspaceCrop(options);
  for (const status of ['ready', 'candidate', 'stale']) {
    const variants = options.variants.filter((v) => v.status === status);
    const choice = variants.find((v) => v.caption.trim()) ?? variants[0];
    if (choice) {
      return variantKey(choice);
    }
    if (status === 'ready' && crop?.key && !crop.adjusted) {
      return crop.key;
    }
  }
  return null;
}
export function workspaceVariant(asset: FrameOptions, artifact?: string | null) {
  const preview = asset.variants.find(
    (v) => v.artifact === artifact && ['ready', 'stale', 'candidate'].includes(v.status),
  );
  return preview ? variantKey(preview) : (exactCropChoice(asset) ?? defaultVariant(asset));
}
