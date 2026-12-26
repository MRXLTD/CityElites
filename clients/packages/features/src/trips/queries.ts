import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

/** A creator's trips ahead, the next one first. */
export function useTrips(enabled = true) {
  const api = useApi();
  return useQuery({ queryKey: ['trips'], queryFn: async () => unwrap(await api.GET('/trips')), enabled });
}

export type Trip = NonNullable<ReturnType<typeof useTrips>['data']>['data'][number];
export type TripBody = { city_id: number; starts_on: string; ends_on: string };

/** Discover and the profile show trips too. */
function useRefresh() {
  const qc = useQueryClient();
  return (data: { data: Trip[]; max: number }) => {
    qc.setQueryData(['trips'], data);
    void qc.invalidateQueries({ queryKey: ['invitations'] });
    void qc.invalidateQueries({ queryKey: ['profile'] });
  };
}

export function useSaveTrip() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async ({ id, ...body }: TripBody & { id?: number }) =>
      id === undefined ? unwrap(await api.POST('/trips', { body })) : unwrap(await api.PUT('/trips/{trip}', { params: { path: { trip: id } }, body })),
    onSuccess: refresh,
  });
}

export function useRemoveTrip() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (id: number) => unwrap(await api.DELETE('/trips/{trip}', { params: { path: { trip: id } } })),
    onSuccess: refresh,
  });
}
