const date = new Intl.DateTimeFormat('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
const time = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });

/** "Sat, 5 Dec · 19:30" */
export const formatSlot = (iso: string): string => {
  const d = new Date(iso);
  return `${date.format(d)} · ${time.format(d)}`;
};

export const formatDay = (iso: string): string => date.format(new Date(iso));

/** "09:42" from a number of seconds. */
export const formatCountdown = (seconds: number): string => {
  const s = Math.max(0, Math.floor(seconds));
  return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
};

import { t, type MessageKey } from '@collabhub/i18n';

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
