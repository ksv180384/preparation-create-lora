import { inject, provide, type InjectionKey } from 'vue';

type Field = 'mask' | 'caption' | 'people';
type Commit = { field: Field; next: number };
type FrameVersions = { commits: Map<number, Commit>; writes: Promise<void> };
const key: InjectionKey<FrameVersions> = Symbol('frameVersions');

export function provideFrameVersions() {
  provide(key, { commits: new Map(), writes: Promise.resolve() });
}

export function useFrameVersion(field: Field) {
  const frame = inject(key)!;
  const { commits } = frame;
  function serialize<T>(write: () => Promise<T>): Promise<T> {
    const current = frame.writes.then(write);
    frame.writes = current.then(
      () => undefined,
      () => undefined,
    );
    return current;
  }
  // Only edits acknowledged in this editor can advance another field's snapshot.
  function expected(version: number) {
    let commit = commits.get(version);
    while (commit && commit.field !== field) {
      version = commit.next;
      commit = commits.get(version);
    }
    return version;
  }
  function committed(previous: number, next: number) {
    commits.set(previous, { field, next });
    return next;
  }
  return { expected, committed, serialize };
}
