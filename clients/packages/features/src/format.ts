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
