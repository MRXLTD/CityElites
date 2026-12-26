import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiFailure, unwrap, useApi } from './api';
import { forget, signedIn, type Me } from './brand';

/** The signed-in user, or null when signed out. */
export function useMe() {
  const api = useApi();
  const qc = useQueryClient();
  return useQuery({
    queryKey: ['me'],
    queryFn: async () => signedIn(qc, unwrap(await api.GET('/session')).user ?? null),
    staleTime: 5 * 60_000,
    retry: false,
  });
}

/** Takes over an answer that says who is signed in, and for which brand. */
export function useSignedIn() {
  const qc = useQueryClient();
  return (user: Me) => void qc.setQueryData(['me'], signedIn(qc, user));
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

export function useLogout() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => {
      await api.POST('/auth/logout');
    },
    onSuccess: () => {
      qc.setQueryData(['me'], signedIn(qc, null));
      forget(qc);
    },
  });
}

export { ApiFailure };
