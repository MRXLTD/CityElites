import { t } from '@collabhub/i18n';
import { Switch } from '@collabhub/ui';
import { UpgradeCard } from '../plans/UpgradeCard';
import { StatusChips } from './Perks';
import { useHouseOptions } from './queries';

/** A date's Instant Book switch; dimmed for a brand whose plan leaves it out. */
export function InstantBook({ id, checked, onChange }: { id: string; checked: boolean; onChange: (on: boolean) => void }) {
  const has = useHouseOptions().data?.plan.instant_book ?? true;
  if (!has && !checked) return <UpgradeCard feature="instant_book" shape="row" />;
  return (
    <span className="flex items-center gap-3">
      <Switch id={id} checked={checked} onCheckedChange={onChange} label={t('builder.instantBook')} />
      <label htmlFor={id}>{t('builder.instantBook')}</label>
    </span>
  );
}

/** With Instant Book: for everyone, or only from a status up; the others ask as usual (user decision 2026-12-25). */
export function InstantFor({ on, value, onChange }: { on: boolean; value: string | null; onChange: (status: string | null) => void }) {
  if (!on) return null;
  return (
    <div className="flex flex-col gap-2">
      <span className="text-sm text-fg-muted">{t('builder.instantFor')}</span>
      <StatusChips value={value} everyone={t('builder.instantForAll')} onChange={onChange} />
    </div>
  );
}
