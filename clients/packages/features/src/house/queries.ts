import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { components } from '@collabhub/api';
import { unwrap, useApi } from '../api';

export type BuilderBody = components['schemas']['StoreInvitationRequest'];
export type HouseInvitation = components['schemas']['BrandInvitationResource'];

export function useDesk() {
  const api = useApi();
  return useQuery({ queryKey: ['house', 'desk'], queryFn: async () => unwrap(await api.GET('/house/desk')), refetchInterval: 30_000 });
}

export function useHouseOptions() {
  const api = useApi();
  return useQuery({ queryKey: ['house', 'options'], queryFn: async () => unwrap(await api.GET('/house/options')), staleTime: 5 * 60_000 });
}

export function useHouseInvitations(scope: 'live' | 'ended' | 'all') {
  const api = useApi();
  return useQuery({
    queryKey: ['house', 'invitations', scope],
    queryFn: async () => unwrap(await api.GET('/house/invitations', { params: { query: { scope } } })),
  });
}

export function useHouseInvitation(code: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['house', 'invitation', code],
    queryFn: async () => unwrap(await api.GET('/house/invitations/{offer}', { params: { path: { offer: code } } })),
  });
}

/** Everything that shows invitations or the desk is stale after a change. */
function useRefresh() {
  const qc = useQueryClient();
  return () => {
    void qc.invalidateQueries({ queryKey: ['house'] });
    void qc.invalidateQueries({ queryKey: ['invitations'] });
  };
}

export function usePublish() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: BuilderBody) => unwrap(await api.POST('/house/invitations', { body })),
    onSuccess: refresh,
  });
}

export function useSetStatus(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (status: 'active' | 'inactive') =>
      unwrap(await api.PATCH('/house/invitations/{offer}', { params: { path: { offer: code } }, body: { status } })),
    onSuccess: refresh,
  });
}

export function useAddSlot(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: { starts_at: string; capacity: number; party_size_max?: number; instant_book?: boolean }) =>
      unwrap(await api.POST('/house/invitations/{offer}/slots', { params: { path: { offer: code } }, body })),
    onSuccess: refresh,
  });
}

export function useRemoveSlot() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (slotId: number) => unwrap(await api.DELETE('/house/slots/{slot}', { params: { path: { slot: slotId } } })),
    onSuccess: refresh,
  });
}

export function useScan() {
  const api = useApi();
  const refresh = useRefresh();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { code: string; collaboration_id?: number }) => unwrap(await api.POST('/house/scan', { body })),
    onSuccess: () => {
      refresh();
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
    },
  });
}

/** Edit any invitation field (title, texts, payment, reach, guests, rules). */
export function useUpdateInvitation(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: Record<string, string | number | boolean | null>) =>
      unwrap(await api.PATCH('/house/invitations/{offer}', { params: { path: { offer: code } }, body: body as never })),
    onSuccess: refresh,
  });
}

export function useUploadCover(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (file: File) => {
      const fd = new FormData();
      fd.append('image', file);
      return unwrap(await api.POST('/house/invitations/{offer}/cover', { params: { path: { offer: code } }, body: {} as never, bodySerializer: () => fd, headers: { 'Content-Type': null as never } }));
    },
    onSuccess: refresh,
  });
}

/** Uploads a new invitation's cover before publishing; returns the token publish needs. */
export function useStageCover() {
  const api = useApi();
  return useMutation({
    mutationFn: async (file: File) => {
      const fd = new FormData();
      fd.append('image', file);
      return unwrap(await api.POST('/house/covers', { body: {} as never, bodySerializer: () => fd, headers: { 'Content-Type': null as never } }));
    },
  });
}
