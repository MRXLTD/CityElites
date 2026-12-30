import { useEffect, useRef } from 'react';
import { useMe } from './session';

/** What people write, and everything else that happens (user decision 2026-12-30). */
export type Chime = 'conversation' | 'update';

/** An open conversation and the red numbers may both notice the same message. */
const TOGETHER = 2_500;
const last: Partial<Record<Chime, number>> = {};

export function playChime(chime: Chime): void {
  const now = Date.now();
  if (now - (last[chime] ?? 0) < TOGETHER) return;
  last[chime] = now;
  void new Audio(`/gfx/sounds/chime-${chime}.mp3`).play().catch(() => undefined);
}

/** Sounds when the other side writes while their conversation is open (user decision 2026-12-30). */
export function useIncomingChime(code: string, messages: { id: number; mine: boolean }[] | undefined): void {
  const on = useMe().data?.notification_sound_enabled ?? false;
  const seen = useRef<{ code: string; id: number } | null>(null);
  useEffect(() => {
    if (!messages) {
      seen.current = null;
      return;
    }
    const was = seen.current;
    const newest = messages.reduce((top, m) => Math.max(top, m.id), 0);
    seen.current = { code, id: Math.max(newest, was?.code === code ? was.id : 0) };
    // What was there when it opened, and older pages, are no news.
    if (on && was?.code === code && messages.some((m) => !m.mine && m.id > was.id)) playChime('conversation');
  }, [code, messages, on]);
}
