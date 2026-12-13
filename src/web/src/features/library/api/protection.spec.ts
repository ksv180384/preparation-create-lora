import { afterEach, expect, it, vi } from 'vitest';
import { apiFetch } from '../../../shared/api/apiFetch';
import { MaskChanged, writeProtection } from './protection';

vi.mock('../../../shared/api/apiFetch', () => ({ apiFetch: vi.fn() }));
afterEach(() => vi.resetAllMocks());

it.each([null, 'initial'])(
  'retries with a fresh frame version when the same mask is still active (%s)',
  async (maskId) => {
    const versions: string[] = [];
    vi.mocked(apiFetch).mockImplementation(async (_url, options) => {
      if (options?.method !== 'POST') {
        return Response.json({ version: 8, mask: maskId ? { id: maskId } : null });
      }
      const form = options.body as FormData;
      versions.push(String(form.get('expected_version')));
      expect(form.get('margin')).toBe('0.02');
      expect(form.get('mask')).toBeInstanceOf(Blob);
      return versions.length === 1
        ? new Response(null, { status: 409 })
        : Response.json({ data: { id: 'saved' } });
    });
    const form = new FormData();
    form.set('margin', '0.02');
    form.set('mask', new Blob(['mask']));
    const result = await writeProtection('frame', form, { version: 6, maskId });
    expect(result).toEqual({ mask: { id: 'saved' }, version: 9 });
    expect(versions).toEqual(['6', '8']);
  },
);

it.each([
  [null, 'created'],
  ['old', 'replaced'],
  ['old', null],
])('stops if the active mask changed from %s to %s', async (before, after) => {
  vi.mocked(apiFetch)
    .mockResolvedValueOnce(new Response(null, { status: 409 }))
    .mockResolvedValueOnce(Response.json({ version: 8, mask: after ? { id: after } : null }));
  await expect(
    writeProtection('frame', new FormData(), { version: 6, maskId: before }),
  ).rejects.toBeInstanceOf(MaskChanged);
  expect(apiFetch).toHaveBeenCalledTimes(2);
});

it('limits retries while other writes keep changing the version', async () => {
  vi.mocked(apiFetch)
    .mockResolvedValueOnce(new Response(null, { status: 409 }))
    .mockResolvedValueOnce(Response.json({ version: 8, mask: null }))
    .mockResolvedValueOnce(new Response(null, { status: 409 }))
    .mockResolvedValueOnce(Response.json({ version: 9, mask: null }));
  await expect(
    writeProtection('frame', new FormData(), { version: 6, maskId: null }),
  ).rejects.toThrow('Повторите сохранение маски');
  expect(apiFetch).toHaveBeenCalledTimes(4);
});
