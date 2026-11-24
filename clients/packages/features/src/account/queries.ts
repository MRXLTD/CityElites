import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export function useAccount() {
  const api = useApi();
  return useQuery({ queryKey: ['account'], queryFn: async () => unwrap(await api.GET('/account')) });
}

type Account = NonNullable<ReturnType<typeof useAccount>['data']>;

function useAccountWrite<V>(fn: (v: V) => Promise<Account>) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: fn,
    onSuccess: (a) => {
      qc.setQueryData(['account'], a);
      qc.setQueryData(['me'], a.user);
    },
  });
}

export function useUpdateAccount() {
  const api = useApi();
  return useAccountWrite(async (body: Record<string, string | null>) => unwrap(await api.PATCH('/account', { body: body as never })));
}

export function useUpdateSocials() {
  const api = useApi();
  return useAccountWrite(async (socials: { platform: string; username: string }[]) =>
    unwrap(await api.PUT('/account/socials', { body: { socials } as never })),
  );
}

export function useUploadPhoto() {
  const api = useApi();
  return useAccountWrite(async (file: File) => {
    const form = new FormData();
    form.append('photo', file);
    return unwrap(await api.POST('/account/photo', { body: {} as never, bodySerializer: () => form, headers: { 'Content-Type': null as never } }));
  });
}

export function useRequestEmail() {
  const api = useApi();
  return useMutation({ mutationFn: async (email: string) => unwrap(await api.POST('/account/email', { body: { email } })) });
}

export function useVerifyEmail() {
  const api = useApi();
  return useAccountWrite(async (code: string) => unwrap(await api.POST('/account/email/verify', { body: { code } })));
}

export function useDeleteAccount() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (password: string) => unwrap(await api.POST('/account/delete', { body: { password } })),
    onSuccess: () => {
      qc.setQueryData(['me'], null);
      qc.removeQueries({ predicate: (q) => q.queryKey[0] !== 'me' });
    },
  });
}

export function useUpdateNiches() {
  const api = useApi();
  return useAccountWrite(async (ids: number[]) => unwrap(await api.PUT('/account/niches', { body: { ids } })));
}

export function useCitySearch(q: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['account', 'city-search', q],
    queryFn: async () => unwrap(await api.GET('/account/cities/search', { params: { query: { q } } })),
    enabled: q.trim().length >= 2,
    staleTime: 10 * 60_000,
  });
}

export function useUpdateCities() {
  const api = useApi();
  const qc = useQueryClient();
  const write = useAccountWrite(async (ids: number[]) => unwrap(await api.PUT('/account/cities', { body: { ids } })));
  return { ...write, mutate: (ids: number[], opts?: Parameters<typeof write.mutate>[1]) => write.mutate(ids, { ...opts, onSuccess: (...args) => { void qc.invalidateQueries({ queryKey: ['me'] }); opts?.onSuccess?.(...args); } }) };
}
