import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export type Reason = 'fake' | 'scam' | 'abuse' | 'explicit' | 'false' | 'illegal' | 'other';
/** What is reported, as the server names it. */
export type Subject = { kind: 'profile'; username: string } | { kind: 'invitation'; code: string } | { kind: 'conversation'; code: string };

export function useReport() {
  const api = useApi();
  return useMutation({
    mutationFn: async ({ subject, ...rest }: { subject: Subject; reason: Reason; details?: string; name?: string; email?: string }) => {
      const { kind, ...which } = subject;
      return unwrap(await api.POST('/reports', { body: { subject: kind, ...which, ...rest } }));
    },
  });
}

/** The members I blocked. */
export function useBlocks() {
  const api = useApi();
  return useQuery({ queryKey: ['blocks'], queryFn: async () => unwrap(await api.GET('/blocks')).data });
}

/** Both change who is seen where: every list is fetched again. */
export function useBlock() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (username: string) => unwrap(await api.POST('/blocks', { body: { username } })).data,
    onSuccess: (list) => {
      qc.setQueryData(['blocks'], list);
      void qc.invalidateQueries({ predicate: (q) => !['blocks', 'me', 'profile', 'thread'].includes(String(q.queryKey[0])) });
    },
  });
}

export function useUnblock() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (username: string) => unwrap(await api.DELETE('/blocks/{username}', { params: { path: { username } } })).data,
    onSuccess: (list) => {
      qc.setQueryData(['blocks'], list);
      void qc.invalidateQueries({ predicate: (q) => q.queryKey[0] !== 'blocks' && q.queryKey[0] !== 'me' });
    },
  });
}
