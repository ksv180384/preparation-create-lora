import { apiData } from '../../../shared/api/apiData';
import type { Filters } from './images';

export type Replacement = { find: string; replace: string };
export type CaptionEntry = {
  id: string;
  name: string;
  before: string;
  after: string;
  state:
    | 'ready'
    | 'applied'
    | 'undone'
    | 'no_match'
    | 'locked'
    | 'too_long'
    | 'conflict'
    | 'undo_conflict';
};
export type CaptionBatch = {
  id: string;
  state: 'preview' | 'applied' | 'undone';
  entries: CaptionEntry[];
};
type CaptionSearch = Replacement & {
  scope: 'selected' | 'filtered';
  filters?: Partial<Filters>;
  ids?: string[];
  include_locked: boolean;
};

export function previewCaptions(collection: string, search: CaptionSearch) {
  return apiData<CaptionBatch>('collections/' + collection + '/caption-batches', 'POST', search);
}

export function changeCaptions(id: string, command: 'apply' | 'undo') {
  return apiData<CaptionBatch>('caption-batches/' + id + '/' + command, 'POST');
}
