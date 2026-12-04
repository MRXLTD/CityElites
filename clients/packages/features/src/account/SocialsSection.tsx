import { t } from '@collabhub/i18n';
import { Button, SegmentedControl, TextField, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { isPlatform, platformName } from '../format';
import { useUpdateSocials } from './queries';

export interface SavedSocial {
  platform: string;
  username: string;
}

/**
 * A creator's social handles: one tab per platform, the selected one's
 * handle below, one Save for all (an empty handle removes that platform).
 * No counts here (user decision): saving re-counts every handle on the
 * server (FollowerSync) and the profile shows the result.
 */
export function SocialsSection({ platforms, saved }: { platforms: string[]; saved: SavedSocial[] }) {
  const save = useUpdateSocials();
  const toast = useToast();
  const toHandles = (list: SavedSocial[]) => Object.fromEntries(list.map((s) => [s.platform, s.username]));
  const [handles, setHandles] = useState<Record<string, string>>(() => toHandles(saved));
  const [tab, setTab] = useState<string>(() => saved[0]?.platform ?? platforms[0] ?? 'instagram');

  useEffect(() => setHandles(toHandles(saved)), [saved]);

  const clean = (v: string) => v.trim().replace(/^@/, '');
  const submit = () =>
    save.mutate(
      platforms.filter((p) => clean(handles[p] ?? '') !== '').map((p) => ({ platform: p, username: clean(handles[p] ?? '') })),
      { onSuccess: () => toast.show(t('account.saved')), onError: (e) => toast.show(errorMessage(e), 'error') },
    );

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
        label={t('account.handleFor', { platform: platformName(tab) })}
        icon="at"
        autoComplete="off"
        autoCapitalize="none"
        spellCheck={false}
        value={handles[tab] ?? ''}
        onChange={(e) => setHandles((h) => ({ ...h, [tab]: e.target.value.replace(/^@/, '') }))}
      />
      <Button className="self-start" disabled={save.isPending} onClick={submit}>
        {t('account.saveSocials')}
      </Button>
    </div>
  );
}
