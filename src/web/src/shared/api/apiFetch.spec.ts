import { afterEach, expect, it, vi } from 'vitest';
import { apiFetch } from './apiFetch';

afterEach(() => vi.unstubAllGlobals());

it('requests JSON by default and keeps header overrides local to one request', async () => {
  const fetch = vi.fn<typeof globalThis.fetch>().mockResolvedValue(new Response());
  vi.stubGlobal('fetch', fetch);
  vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=session-token' });

  const overrides = new Headers({ accept: 'text/csv' });
  await apiFetch('/api/export', { headers: overrides });
  await apiFetch('/api/health', { cache: 'no-store' });

  const first = new Headers(fetch.mock.calls[0][1]?.headers);
  expect(first.get('Accept')).toBe('text/csv');
  const [path, options] = fetch.mock.calls[1];
  expect(path).toBe('/api/health');
  expect(options).toMatchObject({ cache: 'no-store', mode: 'same-origin' });
  const headers = new Headers(options?.headers);
  expect(headers.get('Accept')).toBe('application/json');
  expect(headers.has('X-XSRF-TOKEN')).toBe(false);
  expect(headers.has('Content-Type')).toBe(false);
});

it('reads the current CSRF cookie on writes and preserves upload headers and body', async () => {
  const fetch = vi.fn<typeof globalThis.fetch>().mockResolvedValue(new Response());
  vi.stubGlobal('fetch', fetch);
  const browser = { cookie: 'locale=ru; XSRF-TOKEN=first%3D' };
  vi.stubGlobal('document', browser);

  const body = new FormData();
  body.append('file', new Blob(['image']), 'image.png');
  const uploadHeaders = new Headers({ 'Idempotency-Key': 'upload-1' });
  await apiFetch('/api/upload', { method: 'POST', headers: uploadHeaders, body });
  browser.cookie = 'XSRF-TOKEN=second%3D';
  await apiFetch('/api/upload', { method: 'post', headers: uploadHeaders, body });

  const first = fetch.mock.calls[0][1];
  const headers = new Headers(first?.headers);
  expect(headers.get('X-XSRF-TOKEN')).toBe('first=');
  expect(headers.get('Idempotency-Key')).toBe('upload-1');
  expect(headers.has('Content-Type')).toBe(false);
  expect(first?.body).toBe(body);
  expect(new Headers(fetch.mock.calls[1][1]?.headers).get('X-XSRF-TOKEN')).toBe('second=');
  expect(uploadHeaders.has('X-XSRF-TOKEN')).toBe(false);
});
