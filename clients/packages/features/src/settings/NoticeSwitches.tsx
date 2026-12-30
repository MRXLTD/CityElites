import { t } from '@collabhub/i18n';
import { Card, Checkbox, useToast } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { useSavePreferences, type Preferences } from './queries';

type Channel = 'email' | 'push';
type Kind = NonNullable<Preferences['notifications']>[number]['kind'];

/** What the two ticks of every row are, above the card on its caption's line (user decision 2026-12-30). */
export const NoticeColumns = () => (
  <div aria-hidden="true" className="ch-caps flex shrink-0 gap-1 text-2xs text-fg-muted">
    <span className="w-11 text-center">{t('settings.email')}</span>
    <span className="w-11 text-center">{t('settings.pushShort')}</span>
  </div>
);

/** One row for each kind of notice, to tick for Email and for Push (user decision 2026-12-30). The kinds and their words come from the server. */
export function NoticeSwitches() {
  const me = useMe();
  const save = useSavePreferences();
  const toast = useToast();
  // A tick shows at once and goes back when it could not be saved.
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
        {rows.map((row) => (
          <div key={row.kind} className="flex items-center gap-1 px-4 py-2.5">
            <div className="min-w-0 flex-1 pr-2">
              <p className="font-display text-base text-fg">{row.label}</p>
              <p className="mt-0.5 text-sm text-fg-muted">{row.hint}</p>
            </div>
            {(['email', 'push'] as const).map((channel) => (
              <Checkbox
                key={channel}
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
