import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import { useSignedIn } from '../session';

export function useJoinOptions() {
  const api = useApi();
  return useQuery({ queryKey: ['join', 'options'], queryFn: async () => unwrap(await api.GET('/join/options')), staleTime: 10 * 60_000 });
}

/** Cities of a country that begin like this, the largest first; without a word, its largest. */
export function useCityNames(country: string, q: string, enabled: boolean) {
  const api = useApi();
  return useQuery({
    queryKey: ['join', 'cities', country, q.toLowerCase()],
    queryFn: async () => unwrap(await api.GET('/join/cities', { params: { query: { country, ...(q ? { q } : {}) } } })),
    enabled: enabled && country !== '',
    placeholderData: keepPreviousData,
    staleTime: 10 * 60_000,
  });
}

/** What a creator asks with (POST /join adds their email). */
export type CreatorForm = {
  name: string;
  born_on: string;
  city_id: number;
  socials: { platform: string; username: string }[];
  languages: string[];
  niche_ids: number[];
};

/** A creator's request: a code is emailed to confirm the address. */
export function useSubmitJoin() {
  const api = useApi();
  return useMutation({ mutationFn: async (body: CreatorForm & { email: string }) => unwrap(await api.POST('/join', { body: body as never })) });
}

/** A brand registers: the same code. */
export function useRegisterBrand() {
  const api = useApi();
  return useMutation({
    /** `from`: the code in the link of the brand that brings them in. */
    mutationFn: async (body: { business_name: string; name: string; email: string; city_id: number; from?: string }) => unwrap(await api.POST('/join/brand', { body })),
  });
}

/** The emailed code opens the account and signs in. */
export function useConfirmJoin() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({
    mutationFn: async (body: { email: string; code: string }) => unwrap(await api.POST('/join/verify', { body })),
    onSuccess: (data) => enter(data.user),
  });
}

/** What a creator asked with the last time. */
export function useMyRequest() {
  const api = useApi();
  return useQuery({ queryKey: ['my-request'], queryFn: async () => unwrap(await api.GET('/me/request')), staleTime: Infinity });
}

/** Asking again: a creator with the form, a brand with nothing (its first setup opens again). */
export function useAskAgainWith() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: CreatorForm | null) => unwrap(await api.POST('/me/request', { body: (body ?? {}) as never })),
    onSuccess: (user) => qc.setQueryData(['me'], user),
  });
}
