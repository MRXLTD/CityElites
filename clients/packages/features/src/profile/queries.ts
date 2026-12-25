import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export function useProfile(username: string, page = 1) {
  const api = useApi();
  return useQuery({
    queryKey: ['profile', username, page],
    queryFn: async () => unwrap(await api.GET('/profiles/{username}', { params: { path: { username }, query: { page } } })),
    // Another page of the same profile: the old one stays until it is there.
    placeholderData: (before, query) => (query?.queryKey[1] === username ? keepPreviousData(before) : undefined),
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
