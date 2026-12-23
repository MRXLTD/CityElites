import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

/** Updates (newest first) and the unread count: the Inbox's second tab. */
export function useNotifications(enabled = true) {
  const api = useApi();
  return useQuery({
    queryKey: ['notifications'],
    queryFn: async () => unwrap(await api.GET('/notifications')),
    refetchInterval: 30_000,
    enabled,
  });
}

export function useMarkAllRead() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => unwrap(await api.POST('/notifications/read')),
    onSuccess: () => Promise.all([qc.invalidateQueries({ queryKey: ['notifications'] }), qc.invalidateQueries({ queryKey: ['inbox', 'summary'] })]),
  });
}
