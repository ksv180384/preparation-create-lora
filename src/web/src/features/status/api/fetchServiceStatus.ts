import { apiFetch } from '../../../shared/api/apiFetch';

type Availability = 'available' | 'unavailable';

export type ServiceStatus = {
  database: Availability;
  realtime: Availability;
};

function isAvailability(value: unknown): value is Availability {
  return value === 'available' || value === 'unavailable';
}

export async function fetchServiceStatus(): Promise<ServiceStatus> {
  const response = await apiFetch('/api/health', {
    cache: 'no-store',
    signal: AbortSignal.timeout(8000),
  });
  if (!response.ok) {
    throw new Error('Health request failed');
  }

  const { data } = await response.json();
  if (!isAvailability(data?.database) || !isAvailability(data?.realtime)) {
    throw new Error('Invalid health response');
  }

  return { database: data.database, realtime: data.realtime };
}
