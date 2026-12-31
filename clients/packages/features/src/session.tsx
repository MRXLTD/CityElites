import { onlineManager, useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { ApiFailure, unwrap, useApi } from './api';
import { forget, signedIn, type Me } from './brand';
import { lastMember } from './offline';

/** Until the server answers again: after 3 seconds, then 6, 12 and so on, at most a minute apart and never all at the same moment. */
export const askAgainAfter = (failures: number) => Math.min(60_000, 3_000 * 2 ** Math.max(0, failures - 1)) * (0.8 + Math.random() * 0.4);

/** The signed-in user, or null when signed out. */
export function useMe() {
  const api = useApi();
  const qc = useQueryClient();
  return useQuery({
    queryKey: ['me'],
    queryFn: async () => {
      try {
        return signedIn(qc, unwrap(await api.GET('/session')).user ?? null);
      } catch (error) {
        // No answer at all: whoever used this browser last reads on in what is kept.
        const last = qc.getQueryData<Me | null>(['me']) ?? (onlineManager.isOnline() ? null : await lastMember(qc));
        if (last && !onlineManager.isOnline()) return signedIn(qc, last);
        throw error;
      }
    },
    // It is the one that finds out whether the server answers again.
    networkMode: 'always',
    staleTime: 5 * 60_000,
    retry: false,
    // A page that opens asks nothing while the server is away: together they asked 15 times a second (2026-12-25).
    retryOnMount: false,
    refetchInterval: (q) => (q.state.data === undefined && q.state.errorUpdateCount > 0 ? askAgainAfter(q.state.errorUpdateCount) : false),
  });
}

/** Nobody knows yet who this is, and the last answer was an error (or none at all). */
export function useAway() {
  const me = useMe();
  return { away: me.data === undefined && me.errorUpdateCount > 0, busy: me.isFetching, again: () => void me.refetch() };
}

/** A page that waits for our team opens by itself once they have decided. */
export function useAskAgain(waiting = true) {
  const qc = useQueryClient();
  useEffect(() => {
    if (!waiting) return;
    const id = window.setInterval(() => void qc.invalidateQueries({ queryKey: ['me'] }), 10_000);
    return () => window.clearInterval(id);
  }, [qc, waiting]);
}

/** Takes over an answer that says who is signed in, and for which brand. */
export function useSignedIn() {
  const qc = useQueryClient();
  return (user: Me) => {
    // What a visitor was told (a private profile, one without Invite) is asked again.
    void qc.invalidateQueries({ predicate: (q) => q.queryKey[0] !== 'me', refetchType: 'none' });
    qc.setQueryData(['me'], signedIn(qc, user));
  };
}

export function useLogin() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({
    mutationFn: async (body: { email: string; password: string }) => unwrap(await api.POST('/auth/login', { body })),
    onSuccess: (data) => enter(data.user),
  });
}

/** Emails a 6-digit code and a one-time sign-in link (always 202). */
/** The login's first step: whoever has no password is sent the code at once. */
export function useStartLogin() {
  const api = useApi();
  return useMutation({
    mutationFn: async (body: { email: string }) => unwrap(await api.POST('/auth/start', { body })),
  });
}

export function useSendLoginCode() {
  const api = useApi();
  return useMutation({
    mutationFn: async (body: { email: string }) => unwrap(await api.POST('/auth/login-code', { body })),
  });
}

export function useLoginWithCode() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({
    mutationFn: async (body: { email: string; code: string }) => unwrap(await api.POST('/auth/login-code/verify', { body })),
    onSuccess: (data) => enter(data.user),
  });
}

/** "Activate your card": the card number from the welcome email, once. */
export function useActivateCard() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({
    mutationFn: async (body: { card_number: string }) => unwrap(await api.POST('/auth/activate', { body })),
    onSuccess: (data) => enter(data.user),
  });
}

/** The emailed sign-in link's token. */
export function useLoginWithLink() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({
    mutationFn: async (body: { token: string }) => unwrap(await api.POST('/auth/login-link', { body })),
    onSuccess: (data) => enter(data.user),
  });
}

export function useForgotPassword() {
  const api = useApi();
  return useMutation({
    mutationFn: async (body: { email: string }) => unwrap(await api.POST('/auth/forgot-password', { body })),
  });
}

/** Trades the emailed 6-digit code for the token `useResetPassword` takes. */
export function useResetCode() {
  const api = useApi();
  return useMutation({
    mutationFn: async (body: { email: string; code: string }) => unwrap(await api.POST('/auth/reset-password/code', { body })),
  });
}

/** Saves the new password and signs in (user decision 2026-12-23). */
export function useResetPassword() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({
    mutationFn: async (body: { token: string; email: string; password: string; password_confirmation: string }) =>
      unwrap(await api.POST('/auth/reset-password', { body })),
    onSuccess: (data) => enter(data.user),
  });
}

/** Whether they have just logged out, paused or cancelled: that leads to the site's Home (user decision 2026-12-31), a page of the app opened without a login to the login. */
let leaving = false;
export const hasLoggedOut = () => leaving;
export const atHome = () => {
  leaving = false;
};

/** Nobody is signed in any more, by their own choice: nothing of the account stays in this window. */
export function goHome(qc: QueryClient) {
  leaving = true;
  qc.setQueryData(['me'], signedIn(qc, null));
  forget(qc);
}

export function useLogout() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => {
      await api.POST('/auth/logout');
    },
    onSuccess: () => goHome(qc),
  });
}

export { ApiFailure };
