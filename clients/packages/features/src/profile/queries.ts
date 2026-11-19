import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export function useProfile(username: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['profile', username],
    queryFn: async () => unwrap(await api.GET('/profiles/{username}', { params: { path: { username } } })),
  });
}

export function useInvite(offerCode: string | null) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { username: string; slot_id?: number; note?: string; location_id?: number }) =>
      unwrap(await api.POST('/house/invitations/{offer}/invite', { params: { path: { offer: offerCode ?? '' } }, body })),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['house'] }),
  });
}
