import { shallowRef } from 'vue';

export type ToastKind = 'info' | 'success' | 'error';
export type Toast = { id: number; text: string; kind: ToastKind };
export const toasts = shallowRef<Toast[]>([]);
let nextId = 0;

export function notify(text: string, kind: ToastKind = 'info') {
  const others = toasts.value.filter((toast) => toast.text !== text || toast.kind !== kind);
  toasts.value = [...others.slice(-2), { id: ++nextId, text, kind }];
}
export function dismissToast(id: number) {
  toasts.value = toasts.value.filter((toast) => toast.id !== id);
}
