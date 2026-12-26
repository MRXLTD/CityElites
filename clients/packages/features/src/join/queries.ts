import { useMutation, useQuery } from '@tanstack/react-query';
import { ApiFailure, unwrap, useApi } from '../api';
import { useSignedIn } from '../session';

export function useJoinOptions() {
  const api = useApi();
  return useQuery({ queryKey: ['join', 'options'], queryFn: async () => unwrap(await api.GET('/join/options')), staleTime: 10 * 60_000 });
}

/** A creator's request (brands register with useRegisterBrand). */
export type JoinForm = {
  email: string;
  name: string;
  city: string;
  socials: { platform: string; username: string }[];
  niche_ids: number[];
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

/** A brand registers: a code is emailed to confirm the address. */
export function useRegisterBrand() {
  const api = useApi();
  return useMutation({
    /** `from`: the code in the link of the brand that brings them in. */
    mutationFn: async (body: { business_name: string; name: string; email: string; from?: string }) => unwrap(await api.POST('/join/brand', { body })),
  });
}

/** The emailed code opens the brand account and signs in. */
export function useConfirmBrand() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({
    mutationFn: async (body: { email: string; code: string }) => unwrap(await api.POST('/join/brand/verify', { body })),
    onSuccess: (data) => enter(data.user),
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
