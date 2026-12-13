import { computed, shallowReactive } from 'vue';

type FrameEdit = { kind: 'crop' | 'mask'; undo: () => void; redo: () => void };

export function createFrameEditHistory() {
  const past = shallowReactive<FrameEdit[]>([]);
  const future = shallowReactive<FrameEdit[]>([]);
  function record(edit: FrameEdit) {
    past.push(edit);
    future.length = 0;
  }
  function undo() {
    const edit = past.pop();
    if (edit) {
      edit.undo();
      future.push(edit);
    }
  }
  function redo() {
    const edit = future.pop();
    if (edit) {
      edit.redo();
      past.push(edit);
    }
  }
  function forgetMask() {
    for (const stack of [past, future]) {
      const keep = stack.filter((edit) => edit.kind !== 'mask');
      stack.splice(0, stack.length, ...keep);
    }
  }
  function shortcut(event: KeyboardEvent) {
    if (
      !(event.ctrlKey || event.metaKey) ||
      event.altKey ||
      event.defaultPrevented ||
      (event.target instanceof Element &&
        event.target.closest('input, textarea, select, [contenteditable=true]'))
    ) {
      return;
    }
    const back = event.code === 'KeyZ' && !event.shiftKey;
    const forward = event.code === 'KeyY' || (event.code === 'KeyZ' && event.shiftKey);
    if ((back && past.length) || (forward && future.length)) {
      event.preventDefault();
      event.stopPropagation();
      if (back) {
        undo();
      } else {
        redo();
      }
    }
  }
  return {
    record,
    undo,
    redo,
    forgetMask,
    shortcut,
    canUndo: computed(() => past.length > 0),
    canRedo: computed(() => future.length > 0),
  };
}
