export function apiFetch(path: `/api/${string}`, options: RequestInit = {}): Promise<Response> {
  const headers = new Headers(options.headers);
  if (!headers.has('Accept')) {
    headers.set('Accept', 'application/json');
  }

  const method = (options.method ?? 'GET').toUpperCase();
  if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method) && !headers.has('X-XSRF-TOKEN')) {
    const token = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1];
    if (token) {
      headers.set('X-XSRF-TOKEN', decodeURIComponent(token));
    }
  }

  return fetch(path, { ...options, headers, mode: 'same-origin' });
}
