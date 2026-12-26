import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import { forget, signedIn } from '../brand';

export function useAccount() {
  const api = useApi();
  return useQuery({
    queryKey: ['account'],
    queryFn: async () => unwrap(await api.GET('/account')),
    // A look at a bio (POST …/proof) is answered here a little later.
    refetchInterval: (q) => (q.state.data?.socials.some((s) => s.proof === 'checking') ? 2_000 : false),
  });
}

type Account = NonNullable<ReturnType<typeof useAccount>['data']>;

/** Signed out: nothing of the account stays in this window. */
function leave(qc: QueryClient) {
  qc.setQueryData(['me'], signedIn(qc, null));
  forget(qc);
}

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
  return useAccountWrite(async (body: Record<string, string | boolean | null>) => unwrap(await api.PATCH('/account', { body: body as never })));
}

export function useUpdateSocials() {
  const api = useApi();
  return useAccountWrite(async (socials: { platform: string; username: string }[]) =>
    unwrap(await api.PUT('/account/socials', { body: { socials } as never })),
  );
}

/** Reads the account's bio for the member's code. */
export function useProveSocial() {
  const api = useApi();
  return useAccountWrite(async (platform: string) => unwrap(await api.POST('/account/socials/{platform}/proof', { params: { path: { platform } } })) as Account);
}

/** One step of the first setup is right. The last one opens the app (`me.setup` is empty then). */
export function useConfirmStep() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (step: string) => unwrap(await api.POST('/me/setup', { body: { step } as never })),
    onSuccess: (user) => qc.setQueryData(['me'], user),
  });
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

/** Cancel my card: the password, or an emailed code for members without one; an optional reason. */
export function useDeleteAccount() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { password?: string; code?: string; reason?: string }) => unwrap(await api.POST('/account/delete', { body: body as never })),
    onSuccess: async (r) => {
      // Somebody who works for another brand too stays signed in, for that one.
      if (r.signed_in) await qc.invalidateQueries({ queryKey: ['me'] });
      else leave(qc);
    },
  });
}

/** Pause membership: signs out everywhere; signing in again reactivates. */
export function usePauseAccount() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => unwrap(await api.POST('/account/pause', { body: {} as never })),
    onSuccess: () => leave(qc),
  });
}

/** An emailed code to confirm Cancel my card (members without a password). */
export function useSendLeaveCode() {
  const api = useApi();
  return useMutation({ mutationFn: async (email: string) => unwrap(await api.POST('/auth/login-code', { body: { email } as never })) });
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

/** Bookings to finish or cancel before pausing. */
export function useOpenBookings() {
  const api = useApi();
  return useQuery({ queryKey: ['account', 'open-bookings'], queryFn: async () => unwrap(await api.GET('/account/open-bookings')).data });
}
