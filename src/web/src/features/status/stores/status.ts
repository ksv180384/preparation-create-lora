import { defineStore } from 'pinia';
import { ref } from 'vue';
import { fetchServiceStatus, type ServiceStatus } from '../api/fetchServiceStatus';

export const useStatusStore = defineStore('status', () => {
  const services = ref<ServiceStatus | null>(null);
  const loading = ref(false);
  const error = ref(false);

  async function refresh() {
    if (loading.value) {
      return;
    }

    loading.value = true;
    error.value = false;

    try {
      services.value = await fetchServiceStatus();
    } catch {
      services.value = null;
      error.value = true;
    } finally {
      loading.value = false;
    }
  }

  return { services, loading, error, refresh };
});
