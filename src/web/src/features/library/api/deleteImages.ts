import { apiData } from '../../../shared/api/apiData';
import type { Asset } from './images';

export type DeletionTarget = Pick<Asset, 'id' | 'original_name' | 'version'>;

export async function getDeletionTargets(collection: string, ids: string[]) {
  const targets: DeletionTarget[] = [];
  for (let offset = 0; offset < ids.length; offset += 500) {
    const batch = await apiData<DeletionTarget[]>(
      'collections/' + collection + '/images/selection',
      'POST',
      { asset_ids: ids.slice(offset, offset + 500) },
    );
    targets.push(...batch);
  }
  return targets;
}

export function deleteImage(target: DeletionTarget) {
  return apiData<{ pending: boolean }>('images/' + target.id + '/permanent', 'DELETE', {
    expected_version: target.version,
    confirmed: true,
  });
}
