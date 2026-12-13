import { apiFetch } from '../../../shared/api/apiFetch';

export type CollectionState = 'active' | 'archived' | 'trash';
export type LibraryCollection = {
  id: string;
  name: string;
  description: string | null;
  version: number;
  archived_at: string | null;
  deleted_at: string | null;
};
export type LibraryCard = LibraryCollection & {
  assets_count: number;
  cover_thumbnail_id: string | null;
};

async function read<T>(response: Response): Promise<T> {
  const payload = await response.json();
  if (!response.ok) {
    throw new Error(
      payload.error?.field_errors?.name?.[0] ?? payload.error?.message_ru ?? 'Ошибка запроса.',
    );
  }
  return payload;
}

export { openSession } from '../../../shared/api/session';

export async function listCollections(state: CollectionState, q: string, cursor?: string) {
  const query = new URLSearchParams({ state, q });
  if (cursor) {
    query.set('cursor', cursor);
  }
  return read<{ data: LibraryCard[]; meta: { next_cursor: string | null } }>(
    await apiFetch(`/api/collections?${query}`, { cache: 'no-store' }),
  );
}

export async function createCollection(name: string, key: string) {
  return read<{ data: LibraryCollection }>(
    await apiFetch('/api/collections', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Idempotency-Key': key },
      body: JSON.stringify({ name }),
    }),
  );
}

export async function changeCollection(
  item: LibraryCollection,
  action: 'rename' | 'archive' | 'unarchive' | 'trash' | 'restore',
  name?: string,
) {
  const body: { expected_version: number; name?: string; archived?: boolean } = {
    expected_version: item.version,
  };
  if (action === 'rename') {
    body.name = name;
  }
  if (action === 'archive' || action === 'unarchive') {
    body.archived = action === 'archive';
  }
  const method = action === 'restore' ? 'POST' : action === 'trash' ? 'DELETE' : 'PATCH';
  return read<{ data: LibraryCollection }>(
    await apiFetch(`/api/collections/${item.id}${action === 'restore' ? '/restore' : ''}`, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    }),
  );
}
