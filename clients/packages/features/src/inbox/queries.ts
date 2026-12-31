import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useRef, useState } from 'react';
import { unwrap, useApi } from '../api';

export interface ThreadMessage {
  id: number;
  mine: boolean;
  /** Who of the brand's team wrote it, for the team itself; null for what you wrote. */
  author: string | null;
  body: string | null;
  photo_url: string | null;
  file: { url: string; name: string; mime: string } | null;
  location: { lat: number; lng: number } | null;
  edited: boolean;
  created_at: string;
  changeable: boolean;
}

export interface ThreadMeta {
  collaboration_id: number;
  code: string;
  status: string;
  title: string;
  other: { name: string; image_url: string | null; elite: boolean; username?: string };
  /** What it is about: shown in the first notice. */
  invitation: { title: string; image_url: string | null; starts_at: string | null; any_time: boolean; by_brand: boolean };
  can_send: boolean;
  lock_reason: string | null;
  other_read_up_to: number;
  events: { type: string; at: string; mine: boolean; starts_at: string | null; any_time?: boolean }[];
  available_actions: string[];
  /** There is more before the first message that came with the first answer. */
  has_older: boolean;
}

/** Unread messages, updates and both together (the nav badge). Cheap, refreshed every 20 seconds and whenever the window regains focus. */
export function useUnread() {
  const api = useApi();
  return useQuery({
    queryKey: ['inbox', 'summary'],
    queryFn: async () => unwrap(await api.GET('/inbox/summary')),
    refetchInterval: 20_000,
  });
}

export function useInbox() {
  const api = useApi();
  return useQuery({
    queryKey: ['inbox', 'list'],
    queryFn: async () => unwrap(await api.GET('/inbox')).data,
    refetchInterval: 15_000,
  });
}

const sortById = (list: ThreadMessage[]) => [...list].sort((a, b) => a.id - b.id);

/**
 * Until the next question, in milliseconds, after so many answers without
 * anything new: 3 seconds while two people are writing, then slower; behind
 * another window a third of a minute. A held request took one of the server's
 * few places for as long as a conversation was open (until 2026-12-26).
 */
export function pace(quiet: number, hidden: boolean): number {
  if (hidden) return 20_000;
  return quiet < 40 ? 3_000 : quiet < 120 ? 6_000 : 15_000;
}

/**
 * One conversation, kept live by asking briefly every few seconds; an answer
 * without anything new is a few letters. The transport is this hook only, so a
 * websocket can replace it without touching a screen.
 */
export function useThread(code: string) {
  const api = useApi();
  const qc = useQueryClient();
  const [meta, setMeta] = useState<ThreadMeta | null>(null);
  const [messages, setMessages] = useState<ThreadMessage[]>([]);
  const [error, setError] = useState<unknown>(null);
  const cursor = useRef({ after: 0, since: '', version: '' });
  /** Asks at once: something was sent, or the window is in front again. */
  const hurry = useRef<() => void>(() => undefined);
  /** Whether scrolling up brings more. Only the first answer and the older pages know: later ones hold just what is new. */
  const [hasOlder, setHasOlder] = useState(false);

  const apply = useCallback((data: Record<string, unknown>) => {
    const incoming = (data.messages ?? []) as ThreadMessage[];
    const removed = new Set((data.removed_ids ?? []) as number[]);
    setMessages((prev) => {
      const map = new Map(prev.map((m) => [m.id, m] as const));
      removed.forEach((r) => map.delete(r));
      incoming.forEach((m) => map.set(m.id, m));
      return sortById([...map.values()]);
    });
    setMeta(data as unknown as ThreadMeta);
    if (cursor.current.after === 0) setHasOlder(data.has_older === true);
    const maxId = Math.max(cursor.current.after, ...incoming.map((m) => m.id));
    cursor.current = { after: maxId, since: String(data.marker ?? ''), version: String(data.version ?? '') };
  }, []);

  useEffect(() => {
    const stop = new AbortController();
    cursor.current = { after: 0, since: '', version: '' };
    setMessages([]);
    setMeta(null);
    setHasOlder(false);

    const run = async () => {
      let first = true;
      let quiet = 0;
      let failed = 0;
      while (!stop.signal.aborted) {
        try {
          const { after, since, version } = cursor.current;
          const res = await api.GET('/collaborations/{collaboration}/thread', {
            params: { path: { collaboration: code }, query: { after, since, version } as never },
            signal: stop.signal,
          });
          const data = unwrap(res) as unknown as Record<string, unknown>;
          if (data.unchanged === true) quiet++;
          else {
            quiet = 0;
            apply(data);
          }
          setError(null);
          failed = 0;
          if (first) void qc.invalidateQueries({ queryKey: ['inbox'] });
          first = false;
        } catch (e) {
          if (stop.signal.aborted) return;
          setError(e);
          failed++;
        }
        const hidden = document.visibilityState === 'hidden';
        await new Promise<void>((resolve) => {
          const id = setTimeout(resolve, failed ? Math.min(60_000, 4_000 * 2 ** (failed - 1)) : pace(quiet, hidden));
          hurry.current = () => {
            clearTimeout(id);
            quiet = 0;
            resolve();
          };
        });
      }
    };
    const back = () => {
      if (document.visibilityState === 'visible') hurry.current();
    };
    document.addEventListener('visibilitychange', back);
    void run();
    return () => {
      stop.abort();
      hurry.current();
      document.removeEventListener('visibilitychange', back);
    };
  }, [api, code, apply, qc]);

  const send = useMutation({
    mutationFn: async (input: { body: string; photo?: File | null; file?: File | null; location?: { lat: number; lng: number } | null }) => {
      const fd = new FormData();
      if (input.body.trim()) fd.append('body', input.body.trim());
      if (input.photo) fd.append('photo', input.photo);
      if (input.file) fd.append('file', input.file);
      if (input.location) {
        fd.append('lat', String(input.location.lat));
        fd.append('lng', String(input.location.lng));
      }
      return unwrap(
        await api.POST('/collaborations/{collaboration}/messages', {
          params: { path: { collaboration: code } },
          body: {} as never,
          bodySerializer: () => fd,
          headers: { 'Content-Type': null as never },
        }),
      ) as unknown as ThreadMessage;
    },
    onSuccess: (m) => {
      setMessages((prev) => sortById([...prev.filter((x) => x.id !== m.id), m]));
      cursor.current.after = Math.max(cursor.current.after, m.id);
      hurry.current();
      void qc.invalidateQueries({ queryKey: ['inbox'] });
    },
  });

  const unsend = useMutation({
    mutationFn: async (messageId: number) => unwrap(await api.DELETE('/messages/{message}', { params: { path: { message: messageId } } })),
    onSuccess: (_r, messageId) => setMessages((prev) => prev.filter((m) => m.id !== messageId)),
  });

  const edit = useMutation({
    mutationFn: async (input: { id: number; body: string }) =>
      unwrap(await api.PATCH('/messages/{message}', { params: { path: { message: input.id } }, body: { body: input.body } })) as unknown as ThreadMessage,
    onSuccess: (m) => setMessages((prev) => prev.map((x) => (x.id === m.id ? m : x))),
  });

  const first = messages[0]?.id;
  const older = useMutation({
    mutationFn: async () =>
      unwrap(await api.GET('/collaborations/{collaboration}/thread/older', { params: { path: { collaboration: code }, query: { before: first ?? 0 } } })) as unknown as { messages: ThreadMessage[]; has_older: boolean },
    onSuccess: (page) => {
      setMessages((prev) => sortById([...page.messages.filter((m) => !prev.some((x) => x.id === m.id)), ...prev]));
      setHasOlder(page.has_older);
    },
  });

  const askNow = useCallback(() => hurry.current(), []);

  return { askNow, meta, messages, error, send, unsend, edit, older, hasOlder: hasOlder && first !== undefined };
}

/** A brand writes before it has decided: the open conversation asks for the news at once. */
export function useStartConversation(code: string, ask: () => void) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => unwrap(await api.POST('/collaborations/{collaboration}/conversation', { params: { path: { collaboration: code } } })),
    onSuccess: () => {
      ask();
      void qc.invalidateQueries({ queryKey: ['collaboration', code] });
    },
  });
}
