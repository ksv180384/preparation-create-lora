import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiFetch } from '../../../shared/api/apiFetch';
import { openSession } from '../../../shared/api/session';
import { subscribe } from '../../../shared/realtime/subscription';

export type Job = {
  id: string;
  collection_id: string;
  status: string;
  control: string;
  version: number;
  total_items: number;
  updated_at: string;
  collection_name: string;
  file_name: string | null;
  file_count: number;
  generation_kind: 'canvas' | 'scene_removal' | null;
  terminal_items: number;
  percent: number | null;
  eta_seconds: number | null;
  completed_files: number;
  failed_files: number;
  stages: Record<string, Record<string, number>>;
  errors: Record<string, number>;
  error_messages?: Record<string, string>;
  counts: Record<string, number>;
};
export const ended = (status: string) =>
  ['completed', 'completed_with_errors', 'failed', 'cancelled'].includes(status);
type Notice = { aggregate_type: string; aggregate_id: string; aggregate_version: number };

export function synchronize(
  load: (ids: string[], active: boolean) => Promise<Job[]>,
  merge: (job: Job) => void,
  known: () => Job[],
  hidden = () => false,
) {
  const versions = new Map<string, number>();
  let online = false,
    pending = false,
    full = false,
    busy = false,
    closed = false;
  let polling: ReturnType<typeof setTimeout> | undefined;
  let flush: ReturnType<typeof setTimeout> | undefined;
  function schedulePoll() {
    clearTimeout(polling);
    if (!closed && !online) {
      polling = setTimeout(
        () => {
          request(false);
          schedulePoll();
        },
        hidden() ? 30000 : 5000,
      );
    }
  }
  function request(all: boolean) {
    if (closed) {
      return;
    }
    pending = true;
    full ||= all;
    if (!busy && !flush) {
      flush = setTimeout(() => {
        flush = undefined;
        void refresh();
      }, 0);
    }
  }
  async function refresh() {
    if (busy || closed) {
      return;
    }
    busy = true;
    pending = false;
    const all = full;
    full = false;
    const requested = new Map(versions);
    const watched = [
      ...new Set([
        ...requested.keys(),
        ...known()
          .filter((j) => !ended(j.status))
          .map((j) => j.id),
      ]),
    ];
    try {
      const rows = await load(watched, !all);
      if (closed) {
        return;
      }
      rows.forEach(merge);
      for (const [id, version] of requested) {
        if (versions.get(id) === version) {
          versions.delete(id);
        }
      }
    } catch {
      if (!closed) {
        full ||= all;
        clearTimeout(flush);
        flush = setTimeout(() => {
          flush = undefined;
          request(all);
        }, 5000);
      }
    } finally {
      busy = false;
      if (pending) {
        request(false);
      }
    }
  }
  return {
    state(status: 'online' | 'offline' | 'connecting') {
      online = status === 'online';
      if (online) {
        clearTimeout(polling);
        request(true);
      } else if (!polling) {
        request(true);
        schedulePoll();
      }
      if (online) {
        polling = undefined;
      }
    },
    event(value: unknown) {
      const e = value as Partial<Notice> | null;
      if (
        e?.aggregate_type !== 'job' ||
        typeof e.aggregate_id !== 'string' ||
        typeof e.aggregate_version !== 'number'
      ) {
        return;
      }
      const old = known().find((j) => j.id === e.aggregate_id)?.version ?? 0;
      if (e.aggregate_version <= Math.max(old, versions.get(e.aggregate_id) ?? 0)) {
        return;
      }
      versions.set(e.aggregate_id, e.aggregate_version);
      if (online) {
        request(false);
      }
    },
    refresh: () => request(true),
    stop() {
      closed = true;
      clearTimeout(flush);
      clearTimeout(polling);
    },
  };
}

export const useJobFeed = defineStore('job-feed', () => {
  const jobs = ref<Job[]>([]),
    connection = ref<'connecting' | 'online' | 'offline'>('connecting'),
    loaded = ref(false),
    error = ref('');
  function merge(row: Job) {
    const index = jobs.value.findIndex((j) => j.id === row.id);
    if (index < 0) {
      jobs.value.push(row);
    } else if (jobs.value[index].version <= row.version) {
      jobs.value[index] = row;
    }
  }
  let reload = () => {};
  function start() {
    const sync = synchronize(
      async (ids, active) => {
        try {
          await openSession();
          const query = new URLSearchParams({ active: active ? '1' : '0' });
          // All active jobs come from the server. Watch IDs also recover newly terminal jobs.
          const pages = Array.from({ length: Math.max(1, Math.ceil(ids.length / 100)) }, (_, i) =>
            ids.slice(i * 100, (i + 1) * 100),
          );
          const rows: Job[] = [];
          for (const page of pages) {
            const params = new URLSearchParams(query);
            page.forEach((id) => params.append('watch[]', id));
            const res = await apiFetch(`/api/jobs?${params}`);
            if (!res.ok) {
              throw new Error('Job feed unavailable');
            }
            rows.push(...(await res.json()).data);
          }
          loaded.value = true;
          error.value = '';
          return rows;
        } catch (cause) {
          error.value = 'Не удалось обновить список задач.';
          throw cause;
        }
      },
      merge,
      () => jobs.value,
      () => document.hidden,
    );
    reload = sync.refresh;
    const unsub = subscribe(
      ['owner:notifications'],
      (state) => {
        connection.value = state;
        sync.state(state);
      },
      sync.event,
    );
    const visible = () => {
      if (!document.hidden) {
        sync.refresh();
      }
    };
    document.addEventListener('visibilitychange', visible);
    return () => {
      unsub();
      sync.stop();
      document.removeEventListener('visibilitychange', visible);
    };
  }
  return { jobs, connection, loaded, error, merge, start, reload: () => reload() };
});
