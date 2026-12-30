import { t } from '@collabhub/i18n';
import { Avatar, PhotoCard } from '@collabhub/ui';
import type { components } from '@collabhub/api';
import { formatSlot, formatTime, statusLabel, statusTone } from '../format';
import { isTop } from '../standing';
import { groupBookings } from './groups';

/**
 * Bookings as the invitation's photo with everything on it, one in a row on phones,
 * under headings by day or by how it ended; on wide screens small groups share a row
 * (user decisions 2026-12-30).
 */
export function BookingCards({ items, scope, brand: side, onOpen }: { items: readonly components['schemas']['CollaborationResource'][]; scope: string; brand: boolean; onOpen: (code: string) => void }) {
  const groups = groupBookings(items, scope, side);
  return (
      <div className="ch-booking-groups">
        {groups.map((g) => (
          <section key={g.key} aria-label={g.title} data-count={Math.min(g.items.length, 4)} className="ch-booking-group">
            {g.title ? (
              <div className="ch-booking-head flex items-baseline justify-between gap-3 md:justify-start">
                <h2 className="font-display text-xl ch-head tracking-tight">{g.title}</h2>
                {g.note ? <p className="text-sm text-fg-muted">{g.note}</p> : null}
              </div>
            ) : null}
            {g.items.map((c) => {
              const brand = c.my_role === 'brand';
              const other = brand ? c.creator : c.brand;
              const when = c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : undefined;
              // Under its day a card needs no more than the time.
              const short = !c.slot ? undefined : scope === 'upcoming' && g.title ? (c.slot.any_time ? t('common.anyTime') : formatTime(c.slot.starts_at)) : when;
              // What is over shows a creator no photo of the host (user decision 2026-12-30).
              const alone = scope === 'past' && !brand;
              const words = brand ? [c.creator.name, c.offer.title] : [c.offer.title, c.brand.name];
              return (
                <PhotoCard
                  key={c.id}
                  shape="large"
                  src={c.offer.cover_url}
                  tag={statusLabel(c.status)}
                  tagState={statusTone(c.status)}
                  tagRight
                  person={alone ? undefined : <Avatar size="chat" name={other.name ?? ''} src={other.image_url ?? undefined} elite={brand && isTop(c.creator.badge)} />}
                  title={words[0] ?? ''}
                  label={[...words, when, statusLabel(c.status)].filter(Boolean).join(', ')}
                  facts={short ? [{ icon: short === when ? 'calendar' : 'time', text: short }] : []}
                  eyebrow={words[1] ?? undefined}
                  onClick={() => onOpen(c.code)}
                />
              );
            })}
          </section>
        ))}
      </div>
  );
}
