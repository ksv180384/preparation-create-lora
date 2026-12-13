export function requestHeaders(options: RequestInit = {}): Headers {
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

  return headers;
}

export async function apiFetch(
  path: `/api/${string}`,
  options: RequestInit = {},
): Promise<Response> {
  try {
    return await fetch(path, { ...options, headers: requestHeaders(options), mode: 'same-origin' });
  } catch (error) {
    if (options.signal?.aborted || !(error instanceof TypeError)) {
      throw error;
    }
    throw new Error('Не удалось связаться со студией. Проверьте подключение и повторите попытку.', {
      cause: error,
    });
  }
}
