import { apiFetch } from './apiFetch';

let opening: Promise<void> | undefined;

export function openSession(): Promise<void> {
  if (!opening) {
    opening = apiFetch('/api/bootstrap')
      .then((response) => {
        if (!response.ok) {
          throw new Error('Не удалось открыть сессию.');
        }
      })
      .catch((error: unknown) => {
        opening = undefined;
        throw error;
      });
  }
  return opening;
}

export function forgetSession(): void {
  opening = undefined;
}
