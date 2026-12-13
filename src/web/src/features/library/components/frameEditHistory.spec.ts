import { expect, it, vi } from 'vitest';
import { createFrameEditHistory } from './frameEditHistory';

it('replays mask and crop edits in order and drops only obsolete mask actions when loading another mask', () => {
  const history = createFrameEditHistory();
  const stroke = { kind: 'mask' as const, undo: vi.fn(), redo: vi.fn() };
  const crop = { kind: 'crop' as const, undo: vi.fn(), redo: vi.fn() };
  history.record(crop);
  history.record(stroke);
  history.undo();
  expect(stroke.undo).toHaveBeenCalledOnce();
  history.undo();
  expect(crop.undo).toHaveBeenCalledOnce();
  history.forgetMask();
  history.redo();
  expect(crop.redo).toHaveBeenCalledOnce();
  expect(history.canRedo.value).toBe(false);
  history.undo();
  history.record(stroke);
  expect(history.canRedo.value).toBe(false);
  history.forgetMask();
  expect(history.canUndo.value).toBe(false);
});
