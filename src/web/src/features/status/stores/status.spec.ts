import { createPinia, setActivePinia } from 'pinia';
import { afterEach, expect, it, vi } from 'vitest';
import { useStatusStore } from './status';

afterEach(() => vi.unstubAllGlobals());

it('clears a previous snapshot if the API becomes unreachable', async () => {
  setActivePinia(createPinia());
  const fetch = vi
    .fn()
    .mockResolvedValueOnce(
      Response.json({ data: { database: 'available', realtime: 'unavailable' } }),
    )
    .mockRejectedValueOnce(new Error('offline'));
  vi.stubGlobal('fetch', fetch);
  const store = useStatusStore();
  await store.refresh();
  expect(store.services?.realtime).toBe('unavailable');
  await store.refresh();
  expect(store.services).toBeNull();
  expect(store.error).toBe(true);
});
