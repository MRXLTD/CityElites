import { t } from '@collabhub/i18n';
import { Switch } from '@collabhub/ui';
import { useHouseOptions } from './queries';

/** A date's Instant Book switch; not there for a brand whose plan leaves it out. */
export function InstantBook({ id, checked, onChange }: { id: string; checked: boolean; onChange: (on: boolean) => void }) {
  const has = useHouseOptions().data?.plan.instant_book ?? true;
  if (!has && !checked) return null;
  return (
    <span className="flex items-center gap-3">
      <Switch id={id} checked={checked} onCheckedChange={onChange} label={t('builder.instantBook')} />
      <label htmlFor={id}>{t('builder.instantBook')}</label>
    </span>
  );
}
