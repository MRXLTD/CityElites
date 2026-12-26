import { useQuery, useQueryClient } from '@tanstack/react-query';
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

/** The brands a creator keeps, the last one saved first. */
export function useSavedBrands() {
  const api = useApi();
  return useQuery({ queryKey: ['saved-brands'], queryFn: async () => unwrap(await api.GET('/saved/brands')).brands });
}

export type Invitation = NonNullable<ReturnType<typeof useInvitations>['data']>['data'][number];

export function useInvitation(code: string) {
  const api = useApi();
  const qc = useQueryClient();
  return useQuery({
    queryKey: ['invitation', code],
    // The list already has it: the drawer opens at its full height instead of growing from a skeleton.
    placeholderData: () =>
      qc
        .getQueriesData<{ data?: Invitation[] }>({ queryKey: ['invitations'] })
        .flatMap(([, list]) => list?.data ?? [])
        .find((i) => i.code === code),
    queryFn: async () => unwrap(await api.GET('/invitations/{offer}', { params: { path: { offer: code } } })),
  });
}

/** Up to three others this creator is eligible for. */
export function useSimilar(code: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['invitations', 'similar', code],
    queryFn: async () => unwrap(await api.GET('/invitations/{offer}/similar', { params: { path: { offer: code } } })).data,
  });
}
