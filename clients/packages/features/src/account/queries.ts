import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { PickedMore } from '../photo/PhotoPicker';
import { unwrap, useApi } from '../api';
import { goHome } from '../session';

export function useAccount() {
  const api = useApi();
  return useQuery({
    queryKey: ['account'],
    queryFn: async () => unwrap(await api.GET('/account')),
  });
}

type Account = NonNullable<ReturnType<typeof useAccount>['data']>;

function useAccountWrite<V>(fn: (v: V) => Promise<Account>) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: fn,
    onSuccess: (a) => {
      qc.setQueryData(['account'], a);
      qc.setQueryData(['me'], a.user);
      void qc.invalidateQueries({ queryKey: ['profile'] });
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

/** Which social media profiles another member has already, asked while they are typed (user decision 2026-12-31). */
export function useTakenSocials(socials: { platform: string; username: string }[]) {
  const api = useApi();
  const typed = JSON.stringify(socials);
  const [asked, setAsked] = useState(typed);
  useEffect(() => {
    const id = setTimeout(() => setAsked(typed), 400);
    return () => clearTimeout(id);
  }, [typed]);
  const check = useQuery({
    queryKey: ['taken-socials', asked],
    queryFn: async () => unwrap(await api.POST('/account/socials/check', { body: { socials: JSON.parse(asked) } as never })),
    enabled: asked !== '[]',
    retry: false,
    staleTime: 10_000,
  });
  const problems: Record<string, string> = Object.fromEntries((check.data?.problems ?? [])
    .filter((p) => (JSON.parse(asked) as typeof socials).find((s) => s.platform === p.platform)?.username === socials.find((s) => s.platform === p.platform)?.username)
    .map((p) => [p.platform, p.message]));
  return {
    problems,
    // Without an answer (no internet), saving says what is wrong.
    ready: Object.keys(problems).length === 0 && (typed === '[]' || check.isError || (asked === typed && check.data !== undefined)),
  };
}

/** Whether another member has this email address or phone number, asked while it is typed (user decision 2026-12-31). */
export function useTakenContact(kind: 'email' | 'phone', value: string, saved = '') {
  const api = useApi();
  const typed = value.trim();
  const [asked, setAsked] = useState(typed);
  useEffect(() => {
    const id = setTimeout(() => setAsked(typed), 400);
    return () => clearTimeout(id);
  }, [typed]);
  // Not before it could be one, and never about what is theirs.
  const worth = (v: string) => v !== '' && v !== saved && (kind === 'email' ? /@.+\../.test(v) : v.length > 7);
  const check = useQuery({
    queryKey: ['taken-contact', kind, asked],
    queryFn: async () => unwrap(await api.POST('/account/contact/check', { body: { [kind]: asked } })),
    enabled: worth(asked),
    retry: false,
    staleTime: 10_000,
  });
  const problem = worth(typed) && asked === typed ? check.data?.[kind] ?? undefined : undefined;
  // Without an answer (no internet), saving says what is wrong.
  return { problem, ready: !problem && (!worth(typed) || check.isError || (asked === typed && check.data !== undefined)) };
}

/** Whether they can have a username (first setup only): `problem` says why not, or is null. */
export function useUsernameCheck(q: string, enabled: boolean) {
  const api = useApi();
  return useQuery({
    queryKey: ['username', q],
    queryFn: async () => unwrap(await api.GET('/account/username', { params: { query: { q } } })),
    enabled,
    retry: false,
    staleTime: 10_000,
  });
}

/** One step of the first setup is right. The last one opens the app (`me.setup` is empty then). */
export function useConfirmStep() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { step: string; password?: string; password_confirmation?: string }) => unwrap(await api.POST('/me/setup', { body: body as never })),
    onSuccess: (user) => qc.setQueryData(['me'], user),
  });
}

type Picked = { file: File } & PickedMore;

/** A photo as the server wants it: the framed square, and the whole picture with the part that is shown. */
function photoForm({ file, original, reframed, frame }: Picked) {
  const form = new FormData();
  form.append('photo', file);
  if (original) form.append('original', original);
  if (reframed) form.append('reframed', '1');
  if (frame) for (const side of ['x', 'y', 'width', 'height'] as const) form.append(`frame[${side}]`, frame[side].toFixed(6));
  return { body: {} as never, bodySerializer: () => form, headers: { 'Content-Type': null as never } };
}

export function useAddPhoto() {
  const api = useApi();
  return useAccountWrite(async (picked: Picked) => unwrap(await api.POST('/account/photos', photoForm(picked))));
}

export function useChangePhoto() {
  const api = useApi();
  return useAccountWrite(async ({ id, ...picked }: Picked & { id: number }) => unwrap(await api.POST('/account/photos/{photo}', { params: { path: { photo: id } }, ...photoForm(picked) })));
}

export function useMainPhoto() {
  const api = useApi();
  return useAccountWrite(async (id: number) => unwrap(await api.POST('/account/photos/{photo}/main', { params: { path: { photo: id } } })));
}

/** The photos in another order; the first one is the main one. */
export function useOrderPhotos() {
  const api = useApi();
  return useAccountWrite(async (ids: number[]) => unwrap(await api.PUT('/account/photos/order', { body: { ids } })));
}

export function useRemovePhoto() {
  const api = useApi();
  return useAccountWrite(async (id: number) => unwrap(await api.DELETE('/account/photos/{photo}', { params: { path: { photo: id } } })));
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
      else goHome(qc);
    },
  });
}

/** Pause membership: signs out everywhere; signing in again reactivates. */
export function usePauseAccount() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => unwrap(await api.POST('/account/pause', { body: {} as never })),
    onSuccess: () => goHome(qc),
  });
}

/** An emailed code that confirms one thing: Cancel my card, or a new password. */
export function useSendConfirmCode(what: 'leave' | 'password' | 'handover') {
  const api = useApi();
  return useMutation({ mutationFn: async () => unwrap(await api.POST('/account/confirm-code', { body: { for: what } })) });
}

export function useUpdateNiches() {
  const api = useApi();
  return useAccountWrite(async (ids: number[]) => unwrap(await api.PUT('/account/niches', { body: { ids } })));
}

export function useUpdateLanguages() {
  const api = useApi();
  return useAccountWrite(async (codes: string[]) => unwrap(await api.PUT('/account/languages', { body: { codes: codes as never } })));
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
  return useAccountWrite(async (ids: number[]) => unwrap(await api.PUT('/account/cities', { body: { ids } })));
}

/** Bookings to finish or cancel before pausing. */
export function useOpenBookings() {
  const api = useApi();
  return useQuery({ queryKey: ['account', 'open-bookings'], queryFn: async () => unwrap(await api.GET('/account/open-bookings')).data });
}
