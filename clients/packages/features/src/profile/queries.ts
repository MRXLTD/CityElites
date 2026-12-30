import type { paths } from '@collabhub/api';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export type Collaborators = NonNullable<paths['/profiles/{username}']['get']['responses'][200]['content']['application/json']['collaborators']>;

export function useProfile(username: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['profile', username],
    queryFn: async () => unwrap(await api.GET('/profiles/{username}', { params: { path: { username } } })),
  });
}

/** More of a profile's collaborations (a brand's open invitations): the first nine come with the profile. */
export function useMoreItems(username: string, list: 'items' | 'past' = 'items') {
  const api = useApi();
  return useInfiniteQuery({
    queryKey: ['profile', username, list],
    queryFn: async ({ pageParam }) => unwrap(await api.GET('/profiles/{username}', { params: { path: { username }, query: { page: pageParam, list } } })),
    initialPageParam: 2,
    getNextPageParam: (last, _all, at) => (at < (list === 'past' ? (last.past?.pages ?? 1) : last.pages) ? at + 1 : undefined),
    enabled: false,
    select: (data) => data.pages.flatMap((p) => (list === 'past' ? (p.past?.items ?? []) : p.items)),
  });
}

/** The creators a brand has worked with: the first twelve come with the profile, more on request. */
export function useCollaborators(username: string) {
  const api = useApi();
  return useInfiniteQuery({
    queryKey: ['profile', username, 'collaborators'],
    queryFn: async ({ pageParam }) => unwrap(await api.GET('/profiles/{username}/collaborators', { params: { path: { username }, query: { page: pageParam } } })).collaborators,
    initialPageParam: 2,
    getNextPageParam: (last) => (last.page < last.pages ? last.page + 1 : undefined),
    enabled: false,
    select: (data) => data.pages.flatMap((p) => p.people),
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
