import { apiFetch, requestHeaders } from '../../../shared/api/apiFetch';
export type Entry = {
  upload_key: string;
  relative_path: string;
  bytes: number;
  status: string;
  message?: string | null;
  asset_id?: string | null;
};
export type Manifest = { key: string; id?: string; entries: Entry[] };
async function read(response: Response) {
  const body = await response.json();
  if (!response.ok) {
    throw new Error(
      Object.values(body.error?.field_errors ?? {})
        .flat()
        .join(' ') ||
        body.error?.message_ru ||
        'Ошибка импорта.',
    );
  }
  return body.data;
}
export async function begin(collection: string, manifest: Manifest): Promise<string> {
  const files = manifest.entries.map(({ upload_key, relative_path, bytes }) => ({
    upload_key,
    relative_path,
    bytes,
  }));
  const data = await read(
    await apiFetch(`/api/collections/${collection}/imports`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Idempotency-Key': manifest.key },
      body: JSON.stringify({ files }),
    }),
  );
  return data.id;
}
export async function inspect(id: string): Promise<Entry[]> {
  return (await read(await apiFetch(`/api/imports/${id}`))).items;
}
export function sendFile(
  batch: string,
  entry: Entry,
  file: File,
  progress: (bytes: number) => void,
): Promise<void> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', '/api/imports/' + batch + '/files');
    requestHeaders({ method: 'POST', headers: { 'Idempotency-Key': entry.upload_key } }).forEach(
      (value, key) => xhr.setRequestHeader(key, value),
    );
    xhr.responseType = 'json';
    xhr.timeout = 120000;
    xhr.upload.onprogress = (e) => {
      if (e.lengthComputable) {
        progress(Math.floor((entry.bytes * e.loaded) / e.total));
      }
    };
    xhr.onload = () => {
      if (xhr.status === 202) {
        resolve();
      } else {
        reject(new Error(xhr.response?.error?.message_ru ?? 'Сервер отклонил файл.'));
      }
    };
    xhr.onerror = xhr.ontimeout = () =>
      reject(new Error('Связь прервалась. Можно повторить передачу.'));
    const data = new FormData();
    data.append('upload_key', entry.upload_key);
    data.append('file', file);
    if (entry.status === 'failed') {
      data.append('retry', '1');
    }
    xhr.send(data);
  });
}
export async function transferEntry(
  batch: string,
  entry: Entry,
  file: File,
  progress: (bytes: number) => void = () => {},
) {
  try {
    await sendFile(batch, entry, file, progress);
    entry.status = 'checking';
    entry.message = null;
  } catch (error) {
    entry.status = 'transfer_error';
    entry.message = error instanceof Error ? error.message : 'Ошибка передачи.';
  }
}
export async function sendLimited<T>(entries: T[], send: (entry: T) => Promise<void>) {
  let index = 0;
  async function next() {
    while (index < entries.length) {
      const entry = entries[index++];
      await send(entry);
    }
  }
  await Promise.all(Array.from({ length: Math.min(3, entries.length) }, next));
}
