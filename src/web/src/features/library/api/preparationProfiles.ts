import { computed, reactive, ref } from 'vue';
import { apiData } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';

export const universalProfile = 'universal-image-caption-v1';
export type PreparationProfile = {
  id: string;
  family: string;
  selectable: boolean;
  resolutions: number[];
  dimension_multiple: number | null;
};
export const profiles = ref<PreparationProfile[]>([]);
const selected = reactive<Record<string, string>>({});
let loading: Promise<void> | undefined;
export async function loadProfiles() {
  if (!profiles.value.length) {
    loading ??= openSession()
      .then(() => apiData<PreparationProfile[]>('trainer-profiles'))
      .then((rows) => {
        profiles.value = rows;
      })
      .finally(() => {
        loading = undefined;
      });
    await loading;
  }
}
export function usePreparationProfile(collection: string) {
  const key = 'preparation-profile:' + collection;
  selected[collection] ??= localStorage.getItem(key) || universalProfile;
  const id = computed({
    get: () => selected[collection],
    set: (value: string) => {
      selected[collection] = value;
      localStorage.setItem(key, value);
    },
  });
  const profile = computed(() => profiles.value.find((row) => row.id === id.value));
  return { id, profile };
}
