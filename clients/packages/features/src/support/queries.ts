import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import type { ThreadMessage } from '../inbox/queries';

export interface SupportMessage extends ThreadMessage {
  staff: boolean;
}

export interface SupportThread {
  code: string;
  subject: string;
  topic: string | null;
  open: boolean;
  closed_by: 'you' | 'support' | null;
  closed_at: string | null;
  created_at: string;
  messages: SupportMessage[];
  staff_read_up_to: number;
}

/** One request: polled every 5 seconds while open (a closed one never changes). */
export function useSupportThread(code: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['support', 'thread', code],
    queryFn: async () => unwrap(await api.GET('/support/tickets/{ticket}', { params: { path: { ticket: code } } })) as unknown as SupportThread,
    refetchInterval: (q) => (q.state.data && !q.state.data.open ? false : 5_000),
  });
}

function form(body: string, attachment?: File | null): FormData {
  const fd = new FormData();
  if (body.trim()) fd.append('body', body.trim());
  if (attachment) fd.append(attachment.type.startsWith('image/') ? 'photo' : 'file', attachment);
  return fd;
}

/** The member's requests, newest activity first, and what a new one can be about. */
export function useTickets() {
  const api = useApi();
  return useQuery({ queryKey: ['support', 'list'], queryFn: async () => unwrap(await api.GET('/support/tickets')), refetchInterval: 30_000 });
}

export function useOpenTicket() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (input: { topic: string; body: string; attachment?: File | null }) => {
      const fd = form(input.body, input.attachment);
      fd.append('topic', input.topic);
      return unwrap(
        await api.POST('/support/tickets', { body: {} as never, bodySerializer: () => fd, headers: { 'Content-Type': null as never } }),
      ) as unknown as SupportThread;
    },
    onSuccess: (thread) => {
      qc.setQueryData(['support', 'thread', thread.code], thread);
      void qc.invalidateQueries({ queryKey: ['support', 'list'] });
      void qc.invalidateQueries({ queryKey: ['inbox', 'summary'] });
    },
  });
}

export function useSupportReply(code: string) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (input: { body: string; attachment?: File | null }) => {
      const fd = form(input.body, input.attachment);
      return unwrap(
        await api.POST('/support/tickets/{ticket}/messages', {
          params: { path: { ticket: code } },
          body: {} as never,
          bodySerializer: () => fd,
          headers: { 'Content-Type': null as never },
        }),
      ) as unknown as SupportMessage;
    },
    onSuccess: (m) => {
      qc.setQueryData<SupportThread>(['support', 'thread', code], (prev) => (prev ? { ...prev, messages: [...prev.messages.filter((x) => x.id !== m.id), m] } : prev));
      void qc.invalidateQueries({ queryKey: ['support', 'list'] });
      void qc.invalidateQueries({ queryKey: ['inbox', 'summary'] });
    },
  });
}

export function useCloseTicket(code: string) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => unwrap(await api.POST('/support/tickets/{ticket}/close', { params: { path: { ticket: code } } })) as unknown as SupportThread,
    onSuccess: (thread) => {
      qc.setQueryData(['support', 'thread', code], thread);
      void qc.invalidateQueries({ queryKey: ['support', 'list'] });
      void qc.invalidateQueries({ queryKey: ['inbox', 'summary'] });
    },
  });
}
