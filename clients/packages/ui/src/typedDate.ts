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
