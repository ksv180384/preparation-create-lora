import { apiFetch } from '../../../shared/api/apiFetch';
import { openSession } from '../../../shared/api/session';
import type { PersonCountDecision } from './personCount';

type Detection = {
  count: number | null;
  confidence: number;
  boxes: { box: number[]; confidence: number }[];
};
export type AnalysisFrame = {
  id: string;
  name: string;
  version: number;
  thumbnail: string | null;
  coverage_tags: Record<string, string> | null;
  reference: boolean;
  similarity_review: string | null;
  similarity: { id: string; score: number; kind: string; suspect: boolean } | null;
  person: PersonCountDecision;
  cv_people?: Detection;
  cv_yoloe?: Detection & { analysis_key: string };
  cv_quality?: { width: number; height: number; sharpness: number };
};
export type DuplicatePair = { first: string; second: string; distance: number; exact: boolean };
export type AnalysisResults = {
  yoloe_available: boolean;
  frames: AnalysisFrame[];
  duplicates: DuplicatePair[];
};
export type AnalysisStage = 'cv_quality' | 'cv_people' | 'cv_embedding' | 'cv_yoloe';
export const stageNames: Record<AnalysisStage, string> = {
  cv_quality: 'Качество и дубли',
  cv_people: 'Число персонажей',
  cv_embedding: 'Сходство с эталоном',
  cv_yoloe: 'Фигуры и маски',
};
export function frameAttention(frame: AnalysisFrame) {
  if (frame.person.decision === 'needs_review') {
    return 'Проверить число персонажей';
  }
  if (frame.similarity?.suspect && !frame.similarity_review) {
    return 'Сверить с эталоном';
  }
  return '';
}
export async function readAnalysis(collection: string): Promise<AnalysisResults> {
  await openSession();
  const response = await apiFetch(`/api/collections/${collection}/analysis`);
  if (!response.ok) {
    throw new Error('Не удалось загрузить результаты анализа.');
  }
  return response.json();
}
export async function startAnalysis(
  collection: string,
  stage: AnalysisStage,
): Promise<{ stage: AnalysisStage; queued: number; running: number; cached: number }> {
  const response = await apiFetch(`/api/collections/${collection}/analysis/${stage}`, {
    method: 'POST',
  });
  if (!response.ok) {
    const body = await response.json().catch(() => null);
    throw new Error(body?.error?.message_ru ?? 'Не удалось запустить проверку.');
  }
  return response.json();
}
