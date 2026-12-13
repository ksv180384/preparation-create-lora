import { apiData } from '../../../shared/api/apiData';
import { apiFetch } from '../../../shared/api/apiFetch';
import { outpaintStatus } from '../components/outpaintStatus';
import { waitForUpdate } from './yoloe';

export type SceneSelection = { normalized_id: string; mask_revision_id: string };
export type SceneVariant = { id: string; artifact_id: string; saved_asset_id: string | null };
type Run = { id: string; state: string; error_message: string | null; artifact_id: string | null };

export function listSceneVariants(asset: string, selection: SceneSelection) {
  const query = new URLSearchParams(selection);
  return apiData<SceneVariant[]>(`images/${asset}/scene-removal?${query}`);
}

export async function sceneVariantPng(variant: SceneVariant, signal: AbortSignal) {
  const response = await apiFetch(`/api/media/${variant.artifact_id}`, { signal });
  if (!response.ok) {
    throw new Error('Не удалось загрузить результат ComfyUI.');
  }
  return response.blob();
}

export async function removeScenePerson(
  asset: string,
  selection: SceneSelection,
  signal: AbortSignal,
  progress: (text: string, runningId: string | null) => void,
  redrawFrom?: string,
  onOpen = false,
) {
  signal.throwIfAborted();
  let run = await apiData<Run | undefined>('images/' + asset + '/scene-removal', 'POST', {
    ...selection,
    redraw_from: redrawFrom,
    on_open: onOpen,
  });
  if (!run) {
    return;
  }
  for (;;) {
    signal.throwIfAborted();
    if (run.state === 'candidate_ready' && run.artifact_id) {
      return run.id;
    }
    const status = outpaintStatus(run.state);
    if (status.terminal) {
      throw new Error(run.error_message ?? status.label);
    }
    progress(run.error_message ?? status.label, run.state === 'cancel_pending' ? null : run.id);
    await waitForUpdate(signal);
    run = await apiData<Run>('generation-runs/' + run.id);
  }
}
