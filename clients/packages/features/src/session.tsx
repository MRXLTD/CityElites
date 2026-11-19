import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiFailure, unwrap, useApi } from './api';

/** The signed-in user, or null when signed out. */
export function useMe() {
  const api = useApi();
  return useQuery({
    queryKey: ['me'],
    queryFn: async () => {
      return unwrap(await api.GET('/session')).user ?? null;
    },
    staleTime: 5 * 60_000,
    retry: false,
  });
}

export function useLogin() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { email: string; password: string }) => unwrap(await api.POST('/auth/login', { body })),
    onSuccess: (data) => qc.setQueryData(['me'], data.user),
  });
}

export function useForgotPassword() {
  const api = useApi();
  return useMutation({
    mutationFn: async (body: { email: string }) => unwrap(await api.POST('/auth/forgot-password', { body })),
  });
}

export function useResetPassword() {
  const api = useApi();
  return useMutation({
    mutationFn: async (body: { token: string; email: string; password: string; password_confirmation: string }) =>
      unwrap(await api.POST('/auth/reset-password', { body })),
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
      qc.setQueryData(['me'], null);
      qc.removeQueries({ predicate: (q) => q.queryKey[0] !== 'me' });
    },
  });
}

export { ApiFailure };
