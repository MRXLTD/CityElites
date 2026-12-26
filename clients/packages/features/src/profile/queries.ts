import type { paths } from '@collabhub/api';
import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export type Collaborators = NonNullable<paths['/profiles/{username}']['get']['responses'][200]['content']['application/json']['collaborators']>;

export function useProfile(username: string, page = 1) {
  const api = useApi();
  return useQuery({
    queryKey: ['profile', username, page],
    queryFn: async () => unwrap(await api.GET('/profiles/{username}', { params: { path: { username }, query: { page } } })),
    // Another page of the same profile: the old one stays until it is there.
    placeholderData: (before, query) => (query?.queryKey[1] === username ? keepPreviousData(before) : undefined),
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
