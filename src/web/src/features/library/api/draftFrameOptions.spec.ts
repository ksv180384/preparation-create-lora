import { describe, expect, it } from 'vitest';
import { exactCropChoice, type FrameOptions, type FrameVariant } from './draftFrameOptions';

const crop: NonNullable<FrameOptions['workspace_crop']> = {
  key: 'current-crop',
  adjusted: false,
  reason: null,
  normalized: 'normalized',
  frame: { source: [800, 600], rect: [100, 0, 600, 600], target: [512, 512] },
};
const asset: FrameOptions = {
  id: 'asset',
  name: 'frame.jpg',
  thumbnail: null,
  caption: '',
  variants: [],
  workspace_crop: crop,
};
const saved: FrameVariant = {
  artifact: 'prepared-crop',
  kind: 'crop',
  status: 'ready',
  matches_workspace: true,
  caption: '',
  target: [512, 512],
  signals: [],
  name: null,
  created_at: '',
};

describe('selection after mask approval', () => {
  it('selects the exact crop until a matching prepared image exists', () => {
    expect(exactCropChoice(asset)).toBe(crop.key);
    expect(exactCropChoice({ ...asset, variants: [{ ...saved, matches_workspace: false }] })).toBe(
      crop.key,
    );
    expect(exactCropChoice({ ...asset, variants: [saved] })).toBe(saved.artifact);
  });

  it('leaves shifted and unavailable crops for explicit selection', () => {
    expect(exactCropChoice({ ...asset, workspace_crop: { ...crop, adjusted: true } })).toBeNull();
    expect(
      exactCropChoice({
        ...asset,
        workspace_crop: { ...crop, key: null, reason: 'PROTECTED_CROP' },
      }),
    ).toBeNull();
    expect(exactCropChoice({ ...asset, workspace_crop: null })).toBeNull();
  });

  it('does not select a pending outpaint in place of a crop', () => {
    expect(
      exactCropChoice({ ...asset, variants: [{ ...saved, kind: 'canvas', status: 'candidate' }] }),
    ).toBeNull();
  });
});
