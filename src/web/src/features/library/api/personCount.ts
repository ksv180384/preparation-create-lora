import { apiData } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';

export type PersonCountDecision = {
  automatic: string;
  decision: string;
  count: number | null;
  detected_count: number | null;
  corrected: boolean;
  reason: string | null;
  can_undo: boolean;
};
export type PersonCountFrame = {
  name: string;
  version: number;
  person: PersonCountDecision;
};

export async function readPersonCount(asset: string) {
  await openSession();
  return apiData<PersonCountFrame>('images/' + asset + '/person-count');
}

export function suggestedCount(person: PersonCountDecision): number | '' {
  return person.count ?? 1;
}
