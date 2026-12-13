import { apiFetch } from './apiFetch';

export function errorText(error: unknown): string {
  return error instanceof Error && error.message ? error.message : 'Не удалось выполнить операцию.';
}

export class ApiResponseError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    options?: ErrorOptions,
  ) {
    super(message, options);
  }
}

export async function apiData<T>(
  path: string,
  method = 'GET',
  data?: unknown,
  idempotencyKey?: string,
): Promise<T> {
  const response = await apiFetch(`/api/${path}`, {
    method,
    headers: {
      ...(data === undefined ? {} : { 'Content-Type': 'application/json' }),
      ...(idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {}),
    },
    body: data === undefined ? undefined : JSON.stringify(data),
  });
  if (response.status === 204) {
    return undefined as T;
  }
  const result = await response.json().catch((error: unknown) => {
    if (!(error instanceof SyntaxError)) {
      throw error;
    }
    throw new ApiResponseError(
      response.status,
      'Студия вернула нечитаемый ответ. Проверьте состояние сервисов.',
      { cause: error },
    );
  });
  if (!response.ok) {
    const fields = Object.values(result.error?.field_errors ?? {}).flat();
    throw new ApiResponseError(
      response.status,
      String(fields[0] ?? result.error?.message_ru ?? 'Ошибка запроса.'),
    );
  }
  return result.data;
}

export async function createOnce<T>(path: string, data: unknown): Promise<T> {
  const storageKey = 'pending-command:' + path;
  const body = JSON.stringify(data);
  const previous = JSON.parse(sessionStorage.getItem(storageKey) ?? 'null');
  const key = previous?.body === body ? previous.key : crypto.randomUUID();
  sessionStorage.setItem(storageKey, JSON.stringify({ body, key }));
  const result = await apiData<T>(path, 'POST', data, key);
  sessionStorage.removeItem(storageKey);
  return result;
}
