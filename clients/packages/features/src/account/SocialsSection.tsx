import { t } from '@collabhub/i18n';
import { Icon, cx, useToast } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { isPlatform, platformName } from '../format';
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
export function SocialsSection({ platforms, saved }: { platforms: string[]; saved: SavedSocial[] }) {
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
      { onSuccess: () => toast.show(t('account.saved')), onError: (e) => toast.show(errorMessage(e), 'error') },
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
            <label
              className={cx(
                'flex h-12 items-center gap-2 rounded-control bg-surface pr-1.5 pl-4 ring-1 ring-inset ring-border transition-colors transition-base focus-within:ring-2 focus-within:ring-focus',
                !added && value === '' && 'text-fg-subtle',
              )}
            >
              {isPlatform(p) ? <Icon name={p} size="sm" className={added || value !== '' ? 'text-fg' : 'text-fg-subtle'} /> : null}
              <span aria-hidden className="text-fg-muted">@</span>
              <input
                ref={(el) => {
                  inputs.current[p] = el;
                }}
                aria-label={t('account.handleFor', { platform: platformName(p) })}
                placeholder={platformName(p)}
                autoComplete="off"
                autoCapitalize="none"
                spellCheck={false}
                value={value}
                onChange={(e) => setHandles((h) => ({ ...h, [p]: e.target.value.replace(/^@/, '') }))}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' && clean(value) !== '' && !unchanged) send(handles);
                }}
                className="min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-fg-subtle"
              />
              <button
                type="button"
                disabled={save.isPending}
                onClick={unchanged ? remove : add}
                aria-label={t(unchanged ? 'account.removeHandle' : 'account.addHandle', { platform: platformName(p) })}
                className={cx(
                  'tap grid size-9 shrink-0 place-items-center rounded-round outline-focus focus-visible:outline-2',
                  unchanged ? 'bg-surface-raised text-fg-muted' : 'bg-action-gradient text-action-fg',
                )}
              >
                <Icon name={unchanged ? 'minus' : 'plus'} size="sm" />
              </button>
            </label>
          </li>
        );
      })}
    </ul>
  );
}
