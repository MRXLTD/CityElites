import { useToast } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { HandleRow } from './HandleRow';
import { SavedMark } from './SavedField';
import { useUpdateSocials } from './queries';
import { useSaved } from './useSaved';

export interface SavedSocial {
  platform: string;
  username: string;
}

/**
 * A creator's social handles as one block of fields (user decision
 * 2026-12-18; no tabs): each row is the platform's icon, "@", the handle and a
 * round button. A platform not added yet is greyed with an accent "+" (focus
 * the field, or save what was typed); an added one has a muted "−" that
 * removes it. What was typed is saved when the field is left (user decision
 * 2026-12-25). No counts here: saving re-counts every handle on the server
 * (FollowerSync) and the profile shows the result.
 */
export function SocialsSection({ platforms, saved, quiet }: { platforms: string[]; saved: SavedSocial[]; /** Doesn't say it was saved (the first setup). */ quiet?: boolean }) {
  const save = useUpdateSocials();
  const toast = useToast();
  const { saved: done, run } = useSaved();
  const toHandles = (list: SavedSocial[]) => Object.fromEntries(list.map((s) => [s.platform, s.username]));
  const savedHandles = toHandles(saved);
  const [handles, setHandles] = useState<Record<string, string>>(savedHandles);
  const inputs = useRef<Record<string, HTMLInputElement | null>>({});

  // What is being typed in another row stays when an answer comes.
  const before = useRef(savedHandles);
  useEffect(() => {
    const was = before.current;
    const now = toHandles(saved);
    before.current = now;
    setHandles((h) => ({ ...now, ...Object.fromEntries(Object.entries(h).filter(([p, v]) => v !== (was[p] ?? '') && v !== '')) }));
  }, [saved]);

  const clean = (v: string) => v.trim().replace(/^@/, '');
  const send = (next: Record<string, string>) =>
    run(() => save.mutateAsync(
      platforms.filter((p) => clean(next[p] ?? '') !== '').map((p) => ({ platform: p, username: clean(next[p] ?? '') })),
    ).catch((e: unknown) => {
      toast.show(errorMessage(e), 'error');
      throw e;
    }));

  return (
    <div className="flex flex-col gap-2">
    <ul className="flex flex-col gap-3">
      {platforms.map((p) => {
        const value = handles[p] ?? '';
        const added = (savedHandles[p] ?? '') !== '';
        const unchanged = added && clean(value) === savedHandles[p];
        const remove = () => {
          const next = { ...handles, [p]: '' };
          setHandles(next);
          void send(next);
        };
        const add = () => (clean(value) === '' ? inputs.current[p]?.focus() : void send(handles));
        /** Left with something new: saved. Left empty: the round button removes an account, not this. */
        const leave = () => {
          if (unchanged || save.isPending) return;
          if (clean(value) !== '') void send(handles);
          else if (added) setHandles((h) => ({ ...h, [p]: savedHandles[p] ?? '' }));
        };
        return (
          <li key={p} onBlur={(e) => { if (e.target instanceof HTMLInputElement) leave(); }}>
            <HandleRow
              ref={(el) => {
                inputs.current[p] = el;
              }}
              platform={p}
              value={value}
              added={unchanged}
              disabled={save.isPending}
              onChange={(v) => setHandles((h) => ({ ...h, [p]: v }))}
              onButton={unchanged ? remove : add}
              onEnter={() => {
                if (clean(value) !== '' && !unchanged) void send(handles);
              }}
            />
          </li>
        );
      })}
    </ul>
    {quiet ? null : <SavedMark on={done} />}
    </div>
  );
}
