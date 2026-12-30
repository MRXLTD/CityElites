import { t, type MessageKey } from '@collabhub/i18n';
import { formatDay, statusLabel } from '../format';

interface Listed {
  status: string;
  slot?: { starts_at: string; any_time: boolean } | null;
}

export interface BookingGroup<T> {
  key: string;
  /** Missing while everything belongs together: then no heading says so. */
  title?: string;
  /** The date beside Today and Tomorrow. */
  note?: string;
  items: T[];
}

const DAY = 86_400_000;

/**
 * What is ahead by day, what is over by how it ended (user decision 2026-12-30). The
 * server puts them in this order; headings only stand where there is more than one group.
 */
export function groupBookings<T extends Listed>(items: readonly T[], scope: string, brand = false, now = Date.now()): BookingGroup<T>[] {
  if (scope !== 'upcoming' && scope !== 'past') return [{ key: 'all', items: [...items] }];
  const groups = new Map<string, BookingGroup<T>>();
  for (const one of items) {
    const key = scope === 'past' ? one.status : one.slot ? formatDay(one.slot.starts_at, one.slot.any_time) : '';
    const group = groups.get(key) ?? { key, items: [], ...(scope === 'past' ? { title: endedAs(one.status, brand) } : dayTitle(key, now)) };
    group.items.push(one);
    groups.set(key, group);
  }
  const all = [...groups.values()];
  return all.length > 1 ? all : all.map(({ key, items: only }) => ({ key, items: only }));
}

const dayTitle = (day: string, now: number): { title: string; note?: string } => {
  const on = (at: number) => formatDay(new Date(at).toISOString());
  if (day === on(now)) return { title: t('bookings.groups.today'), note: day };
  if (day === on(now + DAY)) return { title: t('bookings.groups.tomorrow'), note: day };
  return { title: day || t('bookings.groups.noDate') };
};

/** Content still on its way belongs to a brand's Past only. */
const endedAs = (status: string, brand: boolean): string => {
  if (brand && (status === 'delivered' || status === 'checked_in')) return t(`bookings.groups.${status}` as MessageKey);
  return statusLabel(status);
};
