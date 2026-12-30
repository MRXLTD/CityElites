// Every date is dd.mm.yyyy, everywhere (user decision 2026-12-30); the member card alone says "Aug 2026".
const dotted = (timeZone?: string) => {
  const f = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone });
  return { format: (d: Date): string => f.format(d).replaceAll('/', '.') };
};
const date = dotted();
const time = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });
// An "any time" slot is a calendar day the server keeps at 23:59 UTC: read its day in UTC, never shifted into the viewer's zone.
const utcDate = dotted('UTC');

/** A date of an invitation; any time that day may lie between two hours on the clock of the place (user decision 2026-12-30). */
export interface SlotTime {
  starts_at: string;
  any_time?: boolean;
  any_from?: string | null;
  any_until?: string | null;
}

/** "19:30", "Any time" or "Any time, 10:00 – 18:00". */
export const slotTime = (s: SlotTime): string => (!s.any_time ? time.format(new Date(s.starts_at)) : s.any_from && s.any_until ? t('common.anyTimeBetween', { from: s.any_from, until: s.any_until }) : t('common.anyTime'));

/** "05.12.2026 · 19:30", or "05.12.2026 · Any time" when the date has no time of day. */
export const formatSlot = (iso: string, anyTime?: boolean): string => slotLine({ starts_at: iso, any_time: anyTime });

/** "Rooftop 22 · Review": whose it is and what kind, above the title on its photo. */
export const whoseLine = (who: string | null | undefined, type?: string | null): string => [who, type ? t(`editor.types.${type}` as MessageKey) : null].filter(Boolean).join(' · ');

/** The same with the hours of an any-time date. */
export const slotLine = (s: SlotTime): string => `${formatDay(s.starts_at, s.any_time)} · ${slotTime(s)}`;

/**
 * A date field plus an optional time field → the slot's API fields. A time is the
 * brand's local time, sent with its offset; no time sends the bare calendar day.
 */
export const slotFields = (day: string, at: string, from?: string, until?: string): { starts_at: string; any_time: boolean; any_from: string | null; any_until: string | null } =>
  at ? { starts_at: new Date(`${day}T${at}`).toISOString(), any_time: false, any_from: null, any_until: null } : { starts_at: day, any_time: true, any_from: from && until ? from : null, any_until: from && until ? until : null };

/** "19:30": a time of today. */
export const formatTime = (iso: string): string => time.format(new Date(iso));

/** The other way: a slot's moment as the date and time fields show it (no time when it has none). */
export const slotInputs = (iso: string, anyTime?: boolean): { day: string; at: string } => {
  if (anyTime) return { day: iso.slice(0, 10), at: '' };
  const d = new Date(iso);
  const two = (n: number) => String(n).padStart(2, '0');
  return { day: `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())}`, at: `${two(d.getHours())}:${two(d.getMinutes())}` };
};

/** "05.12.2026": a day; an any-time date is read in UTC so it never shifts. */
export const formatDay = (iso: string, anyTime = false): string => (anyTime ? utcDate : date).format(new Date(iso));

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
/** "Aug 2026": since when somebody is a member, on their card. */
export const formatMonth = (iso: string): string => {
  const d = new Date(iso);
  return `${MONTHS[d.getMonth()]} ${d.getFullYear()}`;
};

/** When a message came: "19:30" today, else its day. */
export const formatWhen = (iso: string): string => (formatDay(iso) === date.format(new Date()) ? formatTime(iso) : formatDay(iso));

/** "€69", "£74.50": what it costs in the currency the server names. */
export const money = (cents: number, currency = 'eur'): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: currency.toUpperCase(), minimumFractionDigits: cents % 100 === 0 ? 0 : 2 }).format(cents / 100);

/** The day of the next date still ahead (invitations keep their past dates), or null when none is. */
export const nextDay = (slots: readonly { starts_at: string; any_time?: boolean }[], now = Date.now()): string | null => {
  const next = slots.filter((s) => new Date(s.starts_at).getTime() > now).sort((a, b) => a.starts_at.localeCompare(b.starts_at))[0];
  return next ? formatDay(next.starts_at, next.any_time) : null;
};

/** When an invitation takes place: its one date (with the time where there is room), or "9 dates from 05.01.2027" (on a narrow card its next one). */
export const datesLine = (slots: readonly { starts_at: string; any_time?: boolean }[], short = false, now = Date.now()): string | null => {
  const ahead = slots.filter((s) => new Date(s.starts_at).getTime() > now).sort((a, b) => a.starts_at.localeCompare(b.starts_at));
  const first = ahead[0];
  if (!first) return null;
  const day = formatDay(first.starts_at, first.any_time);
  if (ahead.length > 1 && !short) return t('discover.datesFrom', { count: ahead.length, day });
  return short || first.any_time ? day : formatSlot(first.starts_at);
};

import type { StatusTone } from '@collabhub/ui';
import { t, type MessageKey } from '@collabhub/i18n';

/** The colour of a booking's status, always on glass (user decision 2026-12-30): requested orange, confirmed green, delivered in the accent, declined and no-show red; completed, expired and cancelled dim white. */
export function statusTone(status: string): StatusTone {
  if (['requested', 'waitlisted', 'disputed'].includes(status)) return 'warning';
  if (['checked_in', 'delivered'].includes(status)) return 'accent';
  if (status === 'confirmed') return 'positive';
  return ['completed', 'expired', 'cancelled'].includes(status) ? 'neutral' : 'negative';
}

export const statusLabel = (status: string): string => t(`bookings.status.${status}` as MessageKey);
export const eventLabel = (type: string): string => {
  const key = `bookings.event.${type}` as MessageKey;
  const label = t(key);
  return label === key ? type : label;
};

const rel = new Intl.RelativeTimeFormat('en-GB', { numeric: 'auto', style: 'short' });
/** "5 min ago", "yesterday", then a date. */
export const formatRelative = (iso: string): string => {
  const diff = (new Date(iso).getTime() - Date.now()) / 1000;
  const abs = Math.abs(diff);
  if (abs < 60) return rel.format(Math.round(diff), 'second');
  if (abs < 3600) return rel.format(Math.round(diff / 60), 'minute');
  if (abs < 86400) return rel.format(Math.round(diff / 3600), 'hour');
  if (abs < 7 * 86400) return rel.format(Math.round(diff / 86400), 'day');
  return formatDay(iso);
};

/** Great-circle distance in km. */
export const distanceKm = (a: { lat: number; lng: number }, b: { lat: number; lng: number }): number => {
  const r = (d: number) => (d * Math.PI) / 180;
  const h = Math.sin(r(b.lat - a.lat) / 2) ** 2 + Math.cos(r(a.lat)) * Math.cos(r(b.lat)) * Math.sin(r(b.lng - a.lng) / 2) ** 2;
  return 6371 * 2 * Math.asin(Math.sqrt(h));
};

/*
 * Standing and figures in words (a user decision: members never see a score,
 * a rate or a percentage). Counts are always digits (user decision 2026-12-25);
 * audiences keep K/M.
 */
export const figure = (n: number): string => n.toLocaleString('en-GB');

export const collaborationsLine = (n: number): string =>
  n <= 0 ? t('standing.noCollabs') : n === 1 ? t('standing.oneCollab') : t('standing.collabs', { count: figure(n) });

/** How quickly they reply, as a short bound for the profile row: <1 hour … <3 weeks, 3 weeks+. */
export const replyShort = (minutes: number | null | undefined): string => {
  if (minutes === null || minutes === undefined) return t('standing.replyNone');
  const h = minutes / 60;
  if (h < 1) return t('standing.replyUnder1h');
  if (h < 2) return t('standing.replyUnder2h');
  if (h < 24) return t('standing.replyUnder1d');
  if (h < 72) return t('standing.replyUnder3d');
  if (h < 168) return t('standing.replyUnder1w');
  if (h < 504) return t('standing.replyUnder3w');
  return t('standing.replyOver3w');
};

export const replyLine = (minutes: number | null | undefined): string => {
  if (minutes === null || minutes === undefined) return t('standing.replyUnknown');
  if (minutes < 60) return t('standing.replyHour');
  if (minutes < 24 * 60) return t('standing.replyDay');
  if (minutes < 72 * 60) return t('standing.replyDays');
  return t('standing.replySlow');
};

/**
 * Follower counts in short (user decision 2026-12-04): one decimal, rounded
 * half up, in K, M or B; anything that rounds below 1K is "<1K".
 * 945 → <1K, 950 → 1K, 1,949 → 1.9K, 1,950 → 2K, 9,950 → 10K,
 * 11,550 → 11.6K, 999,950 → 1M, 15,900,811 → 15.9M.
 */
export const shortCount = (n: number): string => {
  // Integer tenths of each unit, half up (no floating-point drift).
  const tenths = (unit: number) => Math.floor((Math.max(0, n) + unit / 20) / (unit / 10));
  const show = (x: number, suffix: string) => `${String(x / 10)}${suffix}`;
  const k = tenths(1_000);
  if (k < 10) return '<1K';
  if (k < 10_000) return show(k, 'K');
  const m = tenths(1_000_000);
  if (m < 10_000) return show(m, 'M');
  return show(tenths(1_000_000_000), 'B');
};
export const audienceLine = (n: number): string => (n > 0 ? t('standing.audienceOf', { count: shortCount(n) }) : t('standing.noAudience'));

/** The brand's share of accepted requests, in words. */
export const welcomeLine = (rate: number | null | undefined): string =>
  rate === null || rate === undefined ? t('standing.noDecisions') : rate >= 75 ? t('standing.welcomesMost') : rate >= 40 ? t('standing.welcomesMany') : t('standing.selective');

/** "1 request", "3 requests", "1,200 requests". */
export const countLine = (n: number, one: MessageKey, many: MessageKey, none?: MessageKey): string =>
  n === 0 && none ? t(none) : n === 1 ? t(one) : t(many, { count: figure(n) });

/** The social platforms the club knows; each has its logo in the icon set under the same name. */
export const PLATFORMS = ['instagram', 'tiktok', 'youtube', 'facebook', 'x'] as const;
export type Platform = (typeof PLATFORMS)[number];
export const isPlatform = (p: string): p is Platform => (PLATFORMS as readonly string[]).includes(p);
/** A handle's public page (mirrors App\\Domain\\Social\\Handle::profileUrl()). */
export const platformUrl = (p: string, handle: string): string | null => {
  const h = encodeURIComponent(handle.replace(/^@/, ''));
  const urls: Record<Platform, string> = {
    instagram: `https://www.instagram.com/${h}/`,
    tiktok: `https://www.tiktok.com/@${h}`,
    youtube: `https://www.youtube.com/@${h}`,
    facebook: `https://www.facebook.com/${h}`,
    x: `https://x.com/${h}`,
  };
  return isPlatform(p) && h ? urls[p] : null;
};
/** "Instagram", "TikTok", "X"… (the platform's own spelling). */
export const platformName = (p: string): string => (isPlatform(p) ? t(`club.platforms.${p}`) : p);

/**
 * A card number as printed (User::isCardNumber): 8 digits, the first four in
 * one of the patterns 1111 / 1212 / 2121 / 1122 / 2211, the last a Luhn check
 * digit. Staff typing a number see a mistake before anything is looked up.
 */
export function isCardNumber(value: string): boolean {
  const n = value.replace(/\s+/g, '');
  if (!/^[1-9]\d{7}$/.test(n)) return false;
  const [a, b, c, d] = n.slice(0, 4).split('');
  const pattern = (a === b && b === c && c === d) || (a !== b && c === a && d === b) || (a === b && c !== a && c === d);
  if (!pattern) return false;
  let sum = 0;
  n.slice(0, 7).split('').reverse().forEach((ch, i) => {
    let v = Number(ch);
    if (i % 2 === 0) {
      v *= 2;
      if (v > 9) v -= 9;
    }
    sum += v;
  });
  return String((10 - (sum % 10)) % 10) === n[7];
}
