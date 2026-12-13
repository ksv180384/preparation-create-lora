import { shallowRef } from 'vue';
import type { PixelSize } from '../components/cropFrame';
import { apiData } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';

type Settings = { crop_resolution: PixelSize | null; version: number };
function collectionCrop(collection: string) {
  const snapshot = shallowRef<Settings>();
  const path = 'collections/' + collection;
  let reading: Promise<void> | undefined;
  function receive(next: Settings) {
    if (!snapshot.value || next.version >= snapshot.value.version) {
      snapshot.value = next;
    }
  }
  function load() {
    reading ??= openSession()
      .then(() => apiData<Settings>(path))
      .then(receive)
      .finally(() => {
        reading = undefined;
      });
    return reading;
  }
  async function save(size: PixelSize | null, version: number) {
    receive(
      await apiData<Settings>(path, 'PATCH', { crop_resolution: size, expected_version: version }),
    );
  }
  return { snapshot, load, save };
}

const collections = new Map<string, ReturnType<typeof collectionCrop>>();
export function useCollectionCrop(collection: string) {
  let settings = collections.get(collection);
  if (!settings) {
    settings = collectionCrop(collection);
    collections.set(collection, settings);
  }
  return settings;
}
