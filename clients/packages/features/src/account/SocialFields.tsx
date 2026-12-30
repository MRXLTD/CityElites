import { t } from '@collabhub/i18n';
import { Icon } from '@collabhub/ui';
import { isPlatform, platformName } from '../format';

export type Handles = Record<string, string>;
const clean = (v: string) => v.trim().replace(/^@/, '');
/** What is filled in, as the server wants it. */
export const toSocials = (platforms: readonly string[], handles: Handles) =>
  platforms.filter((p) => clean(handles[p] ?? '') !== '').map((p) => ({ platform: p, username: clean(handles[p] ?? '') }));
export const toHandles = (platforms: readonly string[], list: readonly { platform: string; username: string }[]): Handles =>
  Object.fromEntries(platforms.map((p) => [p, list.find((s) => s.platform === p)?.username ?? '']));

/** Social media profiles: a field for every platform, empty = none (user decision 2026-12-30: no plus and minus). */
export function SocialFields({ platforms, handles, onChange }: { platforms: readonly string[]; handles: Handles; onChange: (handles: Handles) => void }) {
  return (
    <ul className="flex flex-col gap-3">
      {platforms.map((p) => {
        const value = handles[p] ?? '';
        return (
          <li key={p}>
            <label className="flex h-12 items-center gap-2 rounded-control bg-surface px-4 ring-1 ring-inset ring-border transition-colors transition-base focus-within:ring-2 focus-within:ring-focus">
              {isPlatform(p) ? <Icon name={p} size="sm" className={value === '' ? 'text-fg-subtle' : 'text-fg'} /> : null}
              <span aria-hidden className={value === '' ? 'text-fg-subtle' : 'text-fg-muted'}>@</span>
              <input
                aria-label={t('account.handleFor', { platform: platformName(p) })}
                placeholder={platformName(p)}
                autoComplete="off"
                autoCapitalize="none"
                spellCheck={false}
                value={value}
                onChange={(e) => onChange({ ...handles, [p]: e.target.value.replace(/^@/, '') })}
                className="min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-fg-subtle"
              />
            </label>
          </li>
        );
      })}
    </ul>
  );
}
