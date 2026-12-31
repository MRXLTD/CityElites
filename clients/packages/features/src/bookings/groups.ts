import { t, type MessageKey } from '@collabhub/i18n';
import { formatDay, statusLabel } from '../format';

interface Listed {
  status: string;
  stage?: string | null;
  initiated_by?: string;
  available_actions?: readonly string[];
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
 * What is going on by where it stands, what is ahead by day, requests by who asked,
 * what is over by how it ended (user decisions 2026-12-30). The
 * server puts them in this order; headings only stand where there is more than one group.
 */
export function groupBookings<T extends Listed>(items: readonly T[], scope: string, brand = false, now = Date.now()): BookingGroup<T>[] {
  const groups = new Map<string, BookingGroup<T>>();
  for (const one of items) {
    const key =
      scope === 'past' ? one.status
      : scope === 'now' ? stageOf(one)
      : scope === 'requests' ? (one.initiated_by === (brand ? 'brand' : 'influencer') ? 'sent' : 'incoming')
      : one.slot ? formatDay(one.slot.starts_at, one.slot.any_time) : '';
    const group = groups.get(key) ?? { key, items: [], ...(scope === 'upcoming' ? dayTitle(key, now) : { title: named(key, scope) }) };
    group.items.push(one);
    groups.set(key, group);
  }
  // What the member has to answer comes before what they wait for.
  const all = scope === 'requests' ? ['incoming', 'sent'].flatMap((key) => groups.get(key) ?? []) : [...groups.values()];
  // What is going on always says how it stands.
  return all.length > 1 || scope === 'now' ? all : all.map(({ key, items: only }) => ({ key, items: only }));
}

/** A question only stands over what this side can answer (user report 2026-12-31): the brand is asked first. */
const stageOf = (one: Listed): string =>
  one.stage === 'arrival' && !['arrived', 'start'].some((a) => one.available_actions?.includes(a)) ? 'unanswered' : (one.stage ?? 'delivery');

const dayTitle = (day: string, now: number): { title: string; note?: string } => {
  const on = (at: number) => formatDay(new Date(at).toISOString());
  if (day === on(now)) return { title: t('bookings.groups.today'), note: day };
  if (day === on(now + DAY)) return { title: t('bookings.groups.tomorrow'), note: day };
  return { title: day || t('bookings.groups.noDate') };
};

const named = (key: string, scope: string): string => {
  if (scope === 'past') return statusLabel(key);
  return scope === 'now' ? t(`bookings.stages.${key}` as MessageKey) : t(key === 'sent' ? 'bookings.scopes.sent' : 'bookings.scopes.incoming');
};

