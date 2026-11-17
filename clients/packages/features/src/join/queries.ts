import { useMutation, useQuery } from '@tanstack/react-query';
import { ApiFailure, unwrap, useApi } from '../api';

export function useJoinOptions() {
  const api = useApi();
  return useQuery({ queryKey: ['join', 'options'], queryFn: async () => unwrap(await api.GET('/join/options')), staleTime: 10 * 60_000 });
}

export type JoinForm = {
  type: 'creator' | 'brand';
  email: string;
  name: string;
  city: string;
  why: string;
  handle?: string;
  socials?: { platform: string; username: string; followers: number }[];
  niche_ids?: number[];
  proof?: File | null;
  business_name?: string;
  phone?: string;
  website?: string;
  registration_number?: string;
  address?: string;
};

/** Laravel reads nested arrays from bracket names: socials[0][platform]. */
function toFormData(form: JoinForm): FormData {
  const fd = new FormData();
  const add = (key: string, value: unknown) => {
    if (value === undefined || value === null || value === '') return;
    if (value instanceof File) fd.append(key, value);
    else if (Array.isArray(value)) value.forEach((v, i) => (typeof v === 'object' ? Object.entries(v as object).forEach(([k, x]) => add(`${key}[${i}][${k}]`, x)) : add(`${key}[${i}]`, v)));
    else fd.append(key, String(value));
  };
  Object.entries(form).forEach(([k, v]) => add(k, v));
  return fd;
}

export function useSubmitJoin() {
  const api = useApi();
  return useMutation({
    mutationFn: async (form: JoinForm) =>
      unwrap(await api.POST('/join', { body: form as never, bodySerializer: () => toFormData(form), headers: { 'Content-Type': null as never } })),
  });
}

export function useInvitation(token: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['join', 'invitation', token],
    queryFn: async () => unwrap(await api.GET('/join/invitation/{token}', { params: { path: { token } } })),
    retry: false,
  });
}

export function useAcceptInvitation(token: string) {
  const api = useApi();
  return useMutation({
    mutationFn: async (password: string) => unwrap(await api.POST('/join/accept', { body: { token, password, password_confirmation: password } })),
  });
}

export { ApiFailure };
