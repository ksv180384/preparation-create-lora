import { expect, it, vi } from 'vitest';
import { synchronize, type Job } from './jobFeed';

it('buffers while loading, ignores duplicate and stale versions, and recovers with a single timer', async () => {
  vi.useFakeTimers();
  let resolve!: (rows: Job[]) => void;
  let version = 1;
  const row = () => ({ id: 'j', version, status: 'running' }) as Job;
  const known: Job[] = [];
  const fetch = vi
    .fn()
    .mockImplementationOnce(
      () =>
        new Promise<Job[]>((r) => {
          resolve = r;
        }),
    )
    .mockImplementation(async () => [row()]);
  const sync = synchronize(
    fetch,
    (j) => {
      known[0] = j;
    },
    () => known,
  );
  const event = (v: number) =>
    sync.event({ aggregate_type: 'job', aggregate_id: 'j', aggregate_version: v });
  try {
    sync.state('online');
    await vi.advanceTimersByTimeAsync(1);
    event(4);
    event(4);
    resolve([row()]);
    version = 4;
    await vi.advanceTimersByTimeAsync(5);
    expect(known[0].version).toBe(4);
    event(1);
    event(4);
    await vi.advanceTimersByTimeAsync(1);
    expect(fetch).toHaveBeenCalledTimes(2);
    sync.state('offline');
    sync.state('offline');
    await vi.advanceTimersByTimeAsync(5100);
    expect(fetch).toHaveBeenCalledTimes(4);
    version = 9;
    sync.state('online');
    await vi.advanceTimersByTimeAsync(10000);
    expect(known[0].version).toBe(9);
    expect(fetch).toHaveBeenCalledTimes(5);
  } finally {
    sync.stop();
    vi.useRealTimers();
  }
});
