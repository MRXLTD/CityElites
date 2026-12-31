import { t } from '@collabhub/i18n';
import { Button, Switch } from '@collabhub/ui';
import { HourField, dayName } from '../DateTimeFields';

export type Day = { day: number; opens: string | null; closes: string | null };

const DAYS = [1, 2, 3, 4, 5, 6, 7] as const;

/** All seven days, those nobody has said anything about closed. */
export const fullWeek = (week: readonly Day[] | null | undefined): Day[] => DAYS.map((day) => week?.find((h) => h.day === day) ?? { day, opens: null, closes: null });

export const weekReady = (week: readonly Day[]): boolean =>
  week.some((h) => h.opens && h.closes) && week.every((h) => (h.opens === null) === (h.closes === null) && h.opens !== '' && h.closes !== '');

/** Seven days, each open or closed; the first one's hours can be used for all. */
export function HoursFields({ week, onChange }: { week: Day[]; onChange: (week: Day[]) => void }) {
  const set = (day: number, part: Partial<Day>) => onChange(week.map((h) => (h.day === day ? { ...h, ...part } : h)));
  const first = week.find((h) => h.opens && h.closes);
  return (
    <>
      <ul className="flex flex-col gap-2">
        {week.map((h) => {
          const name = dayName(h.day);
          return (
            <li key={h.day} className="flex min-h-12 items-center gap-3">
              <Switch label={name} checked={h.opens !== null} onCheckedChange={(on) => set(h.day, on ? { opens: first?.opens ?? '12:00', closes: first?.closes ?? '22:00' } : { opens: null, closes: null })} />
              <span className="min-w-0 flex-1"><span aria-hidden="true" className="md:hidden">{name.slice(0, 3)}</span><span className="max-md:sr-only">{name}</span></span>
              {h.opens === null ? <span className="text-fg-muted">{t('about.closed')}</span> : (
                <span className="ch-times flex items-center gap-2">
                  <HourField hideLabel label={t('about.opens', { day: name })} value={h.opens} onChange={(v) => set(h.day, { opens: v })} />
                  <HourField hideLabel label={t('about.closes', { day: name })} value={h.closes ?? ''} onChange={(v) => set(h.day, { closes: v })} />
                </span>
              )}
            </li>
          );
        })}
      </ul>
      {first ? <Button variant="secondary" className="self-start" onClick={() => onChange(week.map((h) => ({ ...h, opens: first.opens, closes: first.closes })))}>{t('about.everyDay', { opens: first.opens ?? '', closes: first.closes ?? '' })}</Button> : null}
    </>
  );
}
