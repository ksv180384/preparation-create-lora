import { it, expect } from 'vitest';
import { sendLimited } from './importFiles';
it('transfers each selected entry once with three uploads at most', async () => {
  let active = 0,
    peak = 0;
  const done: number[] = [];
  await sendLimited([1, 2, 3, 4, 5, 6, 7], async (key) => {
    active++;
    peak = Math.max(active, peak);
    await new Promise((r) => setTimeout(r, 3));
    done.push(key);
    active--;
  });
  expect(peak).toBe(3);
  expect(done.sort()).toEqual([1, 2, 3, 4, 5, 6, 7]);
});
