/** A date as it is typed, dd.mm.yyyy, and as the server has it, yyyy-mm-dd. */
export const isoToTyped = (iso: string): string => (/^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso.split('-').reverse().join('.') : '');

/** What was typed so far, with its dots: "2612" is "26.12", "5/1/" is "05.01.". The browser's own fill-in writes 1996-04-12. */
export function typeDate(raw: string): string {
  const text = raw.trim();
  if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return isoToTyped(text);
  const padded = text.replace(/^(\d)\D/, '0$1.').replace(/^(\d{2})\D(\d)\D/, '$1.0$2.');
  const digits = padded.replace(/\D/g, '').slice(0, 8);
  const parts = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('.');
  // A dot (or a slash) somebody typed stays; one of ours appears with the next digit, so it can be deleted.
  return /\D$/.test(padded) && (digits.length === 2 || digits.length === 4) ? `${parts}.` : parts;
}

/** The day, or "" while it isn't whole or isn't in any calendar (31.02.2026). */
export function typedToIso(typed: string): string {
  const m = /^(\d{2})\.(\d{2})\.(\d{4})$/.exec(typed);
  if (!m) return '';
  const iso = `${m[3]}-${m[2]}-${m[1]}`;
  const day = new Date(`${iso}T00:00:00Z`);
  return !Number.isNaN(day.getTime()) && day.toISOString().slice(0, 10) === iso ? iso : '';
}

/** A time as it is typed, hh:mm: "1830" is "18:30", "9.30" is "09:30". */
export function typeTime(raw: string): string {
  const padded = raw.trim().replace(/^(\d)\D/, '0$1:').replace(/^([3-9])/, '0$1');
  const digits = padded.replace(/\D/g, '').slice(0, 4);
  const parts = [digits.slice(0, 2), digits.slice(2)].filter(Boolean).join(':');
  return /\D$/.test(padded) && digits.length === 2 ? `${parts}:` : parts;
}

/** The time, or "" while it isn't whole or on no clock (25:00). */
export const typedToTime = (typed: string): string => (/^([01]\d|2[0-3]):[0-5]\d$/.test(typed) ? typed : '');

/** The hour alone, once somebody has left the field, is that hour: "18" is "18:00". */
export const wholeTime = (typed: string): string => typedToTime(typed) || typedToTime(`${typed.replace(':', '')}:00`) || typed;

/** The days of a month ("2026-12") in rows that begin on Monday, with nothing where another month's would be. */
export function monthDays(month: string): (string | null)[] {
  const [y = 0, m = 1] = month.split('-').map(Number);
  const before = (new Date(Date.UTC(y, m - 1, 1)).getUTCDay() + 6) % 7;
  const count = new Date(Date.UTC(y, m, 0)).getUTCDate();
  return [...Array<null>(before).fill(null), ...Array.from({ length: count }, (_, i) => `${month}-${String(i + 1).padStart(2, '0')}`)];
}

/** The month so many months on. */
export function monthOn(month: string, by: number): string {
  const [y = 0, m = 1] = month.split('-').map(Number);
  return new Date(Date.UTC(y, m - 1 + by, 1)).toISOString().slice(0, 7);
}
