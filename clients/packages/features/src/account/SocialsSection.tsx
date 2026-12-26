import { t } from '@collabhub/i18n';
import { useToast } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { HandleRow } from './HandleRow';
import { useUpdateSocials } from './queries';

export interface SavedSocial {
  platform: string;
  username: string;
}

/**
 * A creator's social handles as one block of fields (user decision
 * 2026-12-18; no tabs): each row is the platform's icon, "@", the handle and a
 * round button. A platform not added yet is greyed with an accent "+" (focus
 * the field, or save what was typed); an added one has a muted "−" that
 * removes it. No counts here: saving re-counts every handle on the server
 * (FollowerSync) and the profile shows the result.
 */
export function SocialsSection({ platforms, saved, quiet }: { platforms: string[]; saved: SavedSocial[]; /** No banner when saved (the first setup). */ quiet?: boolean }) {
  const save = useUpdateSocials();
  const toast = useToast();
  const toHandles = (list: SavedSocial[]) => Object.fromEntries(list.map((s) => [s.platform, s.username]));
  const savedHandles = toHandles(saved);
  const [handles, setHandles] = useState<Record<string, string>>(savedHandles);
  const inputs = useRef<Record<string, HTMLInputElement | null>>({});

  useEffect(() => setHandles(toHandles(saved)), [saved]);

  const clean = (v: string) => v.trim().replace(/^@/, '');
  const send = (next: Record<string, string>) =>
    save.mutate(
      platforms.filter((p) => clean(next[p] ?? '') !== '').map((p) => ({ platform: p, username: clean(next[p] ?? '') })),
      { onSuccess: () => { if (!quiet) toast.show(t('account.saved')); }, onError: (e) => toast.show(errorMessage(e), 'error') },
    );

  return (
    <ul className="flex flex-col gap-3">
      {platforms.map((p) => {
        const value = handles[p] ?? '';
        const added = (savedHandles[p] ?? '') !== '';
        const unchanged = added && clean(value) === savedHandles[p];
        const remove = () => {
          const next = { ...handles, [p]: '' };
          setHandles(next);
          send(next);
        };
        const add = () => (clean(value) === '' ? inputs.current[p]?.focus() : send(handles));
        return (
          <li key={p}>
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
                if (clean(value) !== '' && !unchanged) send(handles);
              }}
            />
          </li>
        );
      })}
    </ul>
  );
}
