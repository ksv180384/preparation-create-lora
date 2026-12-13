import { effectScope } from 'vue';
import { afterEach, expect, it, vi } from 'vitest';
import { detectFrame, prepareMask, type MaskProposal } from '../api/yoloe';
import { useCharacterMask } from './useCharacterMask';

vi.mock('../api/yoloe', () => ({ detectFrame: vi.fn(), prepareMask: vi.fn(), searchProgress: {} }));
const proposal = { artifact: 'mask', confidence: 0.9, model_version: 'test' };
afterEach(() => vi.resetAllMocks());

function pendingMask() {
  vi.mocked(detectFrame).mockResolvedValue({
    status: 'succeeded',
    version: 1,
    available: true,
    analysis_key: 'frame',
    boxes: [{ box: [0.2, 0.2, 0.8, 0.8], confidence: 0.9 }],
  });
  let resolve!: (value: MaskProposal) => void;
  vi.mocked(prepareMask).mockReturnValue(
    new Promise<MaskProposal>((done) => {
      resolve = done;
    }),
  );
  return () => resolve(proposal);
}

it('asks before replacing a mask drawn while segmentation was running', async () => {
  const finish = pendingMask();
  const scope = effectScope();
  let painted = false;
  const install = vi.fn().mockResolvedValue(undefined);
  const detected = vi.fn();
  const mask = scope.run(() => useCharacterMask('frame', () => painted, install, detected))!;
  const run = mask.start();
  await Promise.resolve();
  expect(mask.phase.value).toBe('segment');
  expect(detected).toHaveBeenCalledOnce();
  painted = true;
  finish();
  await run;
  expect(mask.phase.value).toBe('replace');
  expect(install).not.toHaveBeenCalled();
  await mask.apply();
  expect(install).toHaveBeenCalledOnce();
  scope.stop();
});

it('ignores a late segmentation result after the editor closes', async () => {
  const finish = pendingMask();
  const scope = effectScope();
  const install = vi.fn();
  const mask = scope.run(() => useCharacterMask('frame', () => false, install, vi.fn()))!;
  const run = mask.start();
  await Promise.resolve();
  scope.stop();
  finish();
  await run;
  expect(install).not.toHaveBeenCalled();
  expect(mask.phase.value).toBe('idle');
});

it.each([0, 2])(
  'refreshes the saved count before choosing a mask when the detector finds %i figures',
  async (count) => {
    const box = { box: [0.1, 0.1, 0.4, 0.4] as [number, number, number, number], confidence: 0.8 };
    vi.mocked(detectFrame).mockResolvedValue({
      status: 'succeeded',
      version: 3,
      available: true,
      analysis_key: 'frame',
      boxes: Array(count).fill(box),
    });
    const scope = effectScope();
    const detected = vi.fn();
    const mask = scope.run(() => useCharacterMask('frame', () => false, vi.fn(), detected))!;
    await mask.start();
    expect(detected).toHaveBeenCalledOnce();
    expect(mask.phase.value).toBe(count ? 'choose' : 'idle');
    expect(prepareMask).not.toHaveBeenCalled();
    scope.stop();
  },
);
