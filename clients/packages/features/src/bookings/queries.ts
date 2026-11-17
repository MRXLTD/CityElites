import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export type Scope = 'requests' | 'upcoming' | 'delivery' | 'past' | 'today';

export function useCollaborations(scope: Scope | undefined) {
  const api = useApi();
  return useQuery({
    queryKey: ['collaborations', scope ?? 'all'],
    queryFn: async () => unwrap(await api.GET('/collaborations', { params: { query: { scope, per_page: 50 } } })),
  });
}

export function useCollaboration(id: number) {
  const api = useApi();
  return useQuery({
    queryKey: ['collaboration', id],
    queryFn: async () => unwrap(await api.GET('/collaborations/{collaboration}', { params: { path: { collaboration: id } } })),
  });
}

/** Runs one of the simple actions (accept, decline, cancel, approve) and refreshes everything that shows bookings. */
export function useAction(id: number, action: 'accept' | 'decline' | 'cancel' | 'approve') {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => {
      const path = `/collaborations/{collaboration}/${action}` as const;
      return unwrap(await api.POST(path, { params: { path: { collaboration: id } }, body: {} as never }));
    },
    onSuccess: (c) => {
      qc.setQueryData(['collaboration', id], c);
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
      void qc.invalidateQueries({ queryKey: ['invitations'] });
    },
  });
}

export function useDeliver(id: number) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { url?: string; note?: string }) =>
      unwrap(await api.POST('/collaborations/{collaboration}/delivery', { params: { path: { collaboration: id } }, body })),
    onSuccess: (c) => {
      qc.setQueryData(['collaboration', id], c);
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
    },
  });
}

export function useIssuePass(id: number) {
  const api = useApi();
  return useMutation({
    mutationFn: async () => unwrap(await api.POST('/collaborations/{collaboration}/pass', { params: { path: { collaboration: id } } })),
  });
}
