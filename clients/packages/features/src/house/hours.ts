import { t } from '@collabhub/i18n';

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

/** What to know about the chosen places on that day: closed, or open at other hours than the ones that are set. `at`: a fixed time. */
export function hoursNotices(places: OpenPlace[], brand: Week | undefined, day: string, range: Range | null, at?: string): string[] {
  if (!day) return [];
  const usual = hoursOn(brand, day);
  return places.flatMap((p) => {
    const open = hoursOn(p.hours, day);
    if (open === undefined) return [];
    if (open === null) return [t('editor.closedThatDay', { place: p.label })];
    const words = t('editor.openThatDay', { place: p.label, from: open.from, until: open.until });
    if (at) return openAt(minutes(at), open) ? [] : [words];
    if (!range) return [];
    return inside(range, open) && (same(open, usual) || same(open, range)) ? [] : [words];
  });
}
