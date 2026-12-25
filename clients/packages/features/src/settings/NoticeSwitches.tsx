import { t } from '@collabhub/i18n';
import { Card, Switch, useToast } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { useSavePreferences, type Preferences } from './queries';

type Channel = 'email' | 'push';
type Kind = NonNullable<Preferences['notifications']>[number]['kind'];

/** One row for each kind of notice, with an Email and a Push switch (user decision 2026-12-25). The kinds and their words come from the server. */
export function NoticeSwitches() {
  const me = useMe();
  const save = useSavePreferences();
  const toast = useToast();
  // A switch moves at once and goes back when it could not be saved.
  const [moving, setMoving] = useState<Record<string, boolean>>({});
  const rows = me.data?.notifications ?? [];
  if (rows.length === 0) return null;

  const change = (kind: string, channel: Channel, on: boolean) => {
    const key = `${kind}.${channel}`;
    setMoving((m) => ({ ...m, [key]: on }));
    save.mutate(
      { notifications: [{ kind: kind as Kind, [channel]: on }] },
      {
        onSuccess: () => toast.show(t('settings.saved')),
        onError: (e) => toast.show(errorMessage(e), 'error'),
        onSettled: () => setMoving((m) => Object.fromEntries(Object.entries(m).filter(([k]) => k !== key))),
      },
    );
  };

  return (
    <div className="flex flex-col gap-2">
      <Card tone="list" padding="none">
        <div aria-hidden="true" className="ch-caps flex justify-end gap-4 px-4 pt-3 text-2xs text-fg-muted">
          <span className="w-12 text-center">{t('settings.email')}</span>
          <span className="w-12 text-center">{t('settings.pushShort')}</span>
        </div>
        {rows.map((row) => (
          <div key={row.kind} className="flex items-center gap-4 px-4 py-3.5">
            <div className="min-w-0 flex-1">
              <p className="font-display text-base text-fg">{row.label}</p>
              <p className="mt-0.5 text-sm text-fg-muted">{row.hint}</p>
            </div>
            {(['email', 'push'] as const).map((channel) => (
              <Switch
                key={channel}
                id={`notice-${row.kind}-${channel}`}
                label={`${row.label}: ${t(channel === 'email' ? 'settings.email' : 'settings.pushShort')}`}
                checked={moving[`${row.kind}.${channel}`] ?? row[channel]}
                onCheckedChange={(on) => change(row.kind, channel, on)}
              />
            ))}
          </div>
        ))}
      </Card>
      <p className="px-4 text-sm text-fg-muted">{t('settings.kindsHint')}</p>
    </div>
  );
}
