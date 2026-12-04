import { t } from '@collabhub/i18n';
import { Button, SegmentedControl, TextField, useToast } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { isPlatform, platformName } from '../format';
import { useUpdateSocials } from './queries';

export interface SavedSocial {
  platform: string;
  username: string;
  following_count: number;
  verified_at?: string | null;
}

/** Re-reads the account while the server counts the saved handles (Bright Data can take ~15s). */
const RECOUNT_AFTER_MS = [4_000, 10_000, 20_000, 35_000];

/**
 * A creator's social handles: one tab per platform, the selected one's
 * handle below, one Save for all. Saving re-counts every handle on the
 * server (FollowerSync), so the counts are re-read for a while afterwards.
 * An empty handle removes that platform.
 */
export function SocialsSection({ platforms, saved, onRecount }: { platforms: string[]; saved: SavedSocial[]; onRecount: () => void }) {
  const save = useUpdateSocials();
  const toast = useToast();
  const toHandles = (list: SavedSocial[]) => Object.fromEntries(list.map((s) => [s.platform, s.username]));
  const [handles, setHandles] = useState<Record<string, string>>(() => toHandles(saved));
  const [tab, setTab] = useState<string>(() => saved[0]?.platform ?? platforms[0] ?? 'instagram');
  const [counting, setCounting] = useState(false);
  const timers = useRef<number[]>([]);

  useEffect(() => setHandles(toHandles(saved)), [saved]);
  useEffect(() => () => timers.current.forEach((id) => window.clearTimeout(id)), []);

  const clean = (v: string) => v.trim().replace(/^@/, '');
  const current = saved.find((s) => s.platform === tab);
  const typed = clean(handles[tab] ?? '');
  const name = platformName(tab);

  const submit = () =>
    save.mutate(
      platforms.filter((p) => clean(handles[p] ?? '') !== '').map((p) => ({ platform: p, username: clean(handles[p] ?? '') })),
      {
        onSuccess: () => {
          toast.show(t('account.saved'));
          timers.current.forEach((id) => window.clearTimeout(id));
          setCounting(true);
          timers.current = RECOUNT_AFTER_MS.map((ms, i) =>
            window.setTimeout(() => {
              onRecount();
              if (i === RECOUNT_AFTER_MS.length - 1) setCounting(false);
            }, ms),
          );
        },
        onError: (e) => toast.show(errorMessage(e), 'error'),
      },
    );

  let status: string;
  if (typed === '') status = t('account.noHandle', { platform: name });
  else if (current?.username !== typed) status = t('account.countOnSave', { platform: name });
  else if (counting) status = t('account.counting');
  else if (current.verified_at) status = t('account.counted', { count: current.following_count.toLocaleString('en-GB'), platform: name });
  else status = t('account.notCounted', { platform: name });

  return (
    <div className="flex flex-col gap-4">
      <SegmentedControl
        block
        iconsOnPhones
        label={t('account.platform')}
        value={tab}
        onValueChange={setTab}
        options={platforms.map((p) => ({
          value: p,
          label: platformName(p),
          icon: isPlatform(p) ? p : undefined,
        }))}
      />
      <TextField
        key={tab}
        label={t('account.handleFor', { platform: name })}
        icon="at"
        autoComplete="off"
        autoCapitalize="none"
        spellCheck={false}
        value={handles[tab] ?? ''}
        onChange={(e) => setHandles((h) => ({ ...h, [tab]: e.target.value.replace(/^@/, '') }))}
      />
      <p className="px-1 text-sm text-fg-muted" aria-live="polite">{status}</p>
      <Button className="self-start" disabled={save.isPending || counting} onClick={submit}>
        {t('account.saveSocials')}
      </Button>
    </div>
  );
}
