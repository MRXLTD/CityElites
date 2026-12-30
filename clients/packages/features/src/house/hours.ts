import { t } from '@collabhub/i18n';
import { formatDay } from '../format';

/** Seven days, 1 = Monday; `opens` null = closed that day. The whole week null: nobody has said. */
export type Week = { day: number; opens: string | null; closes: string | null }[] | null;
export interface OpenPlace { label: string; hours: Week }
export interface Range { from: string; until: string }

/** The opening hours of a calendar day ("2027-01-05"): null = closed, undefined = not known. */
export function hoursOn(week: Week | undefined, day: string): Range | null | undefined {
  if (!week || !day) return undefined;
  const date = new Date(`${day}T12:00:00`);
  if (Number.isNaN(date.getTime())) return undefined;
  const on = week.find((h) => h.day === (date.getDay() || 7));
  return on?.opens && on.closes ? { from: on.opens, until: on.closes } : null;
}

const minutes = (at: string) => Number(at.slice(0, 2)) * 60 + Number(at.slice(3, 5));
/** An end before the start is after midnight. */
const span = (r: Range): [number, number] => {
  const from = minutes(r.from);
  const until = minutes(r.until);
  return [from, until <= from ? until + 1440 : until];
};
const inside = (r: Range, open: Range): boolean => {
  const [a, b] = span(r);
  const [from, until] = span(open);
  return (a >= from && b <= until) || (a + 1440 >= from && b + 1440 <= until);
};
const openAt = (at: number, open: Range): boolean => {
  const [from, until] = span(open);
  return (at >= from && at < until) || at + 1440 < until;
};
const same = (a: Range | null | undefined, b: Range | null | undefined) => a?.from === b?.from && a?.until === b?.until;

/** What "Any time" begins with (user decision 2026-12-30): the hours of the first place that is open, or the brand's. */
export function usualHours(places: OpenPlace[], brand: Week | undefined, day: string): Range | undefined {
  const known = places.length ? places.map((p) => hoursOn(p.hours, day)) : [hoursOn(brand, day)];
  return known.find((r): r is Range => !!r);
}

/** The hours that are set for a day: a range, or `at`, a fixed time. */
export interface SetHours { day: string; range: Range | null; at?: string }

/** The chosen places that are closed that day (null), or open at other hours than the ones that are set. */
function others(places: OpenPlace[], brand: Week | undefined, { day, range, at }: SetHours): { place: string; open: Range | null }[] {
  if (!day) return [];
  const usual = hoursOn(brand, day);
  return places.flatMap((p) => {
    const open = hoursOn(p.hours, day);
    if (open === undefined) return [];
    const fits = open !== null && (at ? openAt(minutes(at), open) : !range || (inside(range, open) && (same(open, usual) || same(open, range))));
    return fits ? [] : [{ place: p.label, open }];
  });
}

/** What to know about the chosen places on one day, beside that day. */
export const hoursNotices = (places: OpenPlace[], brand: Week | undefined, day: string, range: Range | null, at?: string): string[] =>
  others(places, brand, { day, range, at }).map(({ place, open }) => (open ? t('editor.openThatDay', { place, ...open }) : t('editor.closedThatDay', { place })));

/** The same about every date, below the places themselves (user decision 2026-12-30): a line for each place and its hours, with the dates. */
export function placesNotices(places: OpenPlace[], brand: Week | undefined, dates: SetHours[]): string[] {
  const found = new Map<string, { place: string; open: Range | null; days: string[] }>();
  for (const d of dates) {
    for (const { place, open } of others(places, brand, d)) {
      const key = JSON.stringify([place, open]);
      const line = found.get(key) ?? { place, open, days: [] };
      const day = formatDay(`${d.day}T12:00:00`);
      if (!line.days.includes(day)) line.days.push(day);
      found.set(key, line);
    }
  }
  return [...found.values()].map(({ place, open, days }) => (open ? t('editor.openOn', { place, ...open, dates: days.join(', ') }) : t('editor.closedOn', { place, dates: days.join(', ') })));
}
