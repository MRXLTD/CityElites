import { useQuery } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export function useInvitations(params: { q?: string; eligible?: boolean }) {
  const api = useApi();
  return useQuery({
    queryKey: ['invitations', params],
    queryFn: async () =>
      unwrap(
        await api.GET('/invitations', {
          params: { query: { q: params.q || undefined, eligible: params.eligible || undefined, per_page: 50 } },
        }),
      ),
  });
}

export function useInvitation(code: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['invitation', code],
    queryFn: async () => unwrap(await api.GET('/invitations/{offer}', { params: { path: { offer: code } } })),
  });
}
