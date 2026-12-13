import { apiData } from '../../../shared/api/apiData';

export type PublishedVersion = {
  id: string;
  draft_id: string;
  name: string | null;
  number: number;
  published_at: string;
  item_count: number;
  diff: { added: string[]; removed: string[]; changed: string[] } | null;
  has_base: boolean;
};
export type DatasetExport = {
  id: string;
  format: 'folder' | 'zip';
  status: 'pending' | 'ready' | 'failed';
  error_code: string | null;
  error_message?: string | null;
};
export function prepareExport(revision: string, format: DatasetExport['format']) {
  return apiData<DatasetExport>('revisions/' + revision + '/exports', 'POST', { format });
}
export function exportStatus(id: string) {
  return apiData<DatasetExport>('exports/' + id);
}
export function archiveFolder(id: string) {
  return apiData<DatasetExport>('exports/' + id + '/zip', 'POST');
}
export function downloadUrl(id: string) {
  return '/api/exports/' + id + '/download';
}
