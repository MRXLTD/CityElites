import { t } from '@collabhub/i18n';
import { Avatar, Button, PhotoCard } from '@collabhub/ui';
import type { components } from '@collabhub/api';
import { formatDay, formatSlot, formatTime, statusLabel, statusTone } from '../format';
import { isTop } from '../standing';
import { groupBookings } from './groups';

type Booking = components['schemas']['CollaborationResource'];
/** What a button below a card opens on the booking's page. */
export type BookingStep = 'deliver' | 'delivery' | 'rate';

/**
 * Bookings as the invitation's photo with everything on it, one in a row on phones,
 * under headings by day or by how it ended; on wide screens small groups share a row
 * (user decisions 2026-12-30). What is going on has its next step as a button below.
 */
export function BookingCards({ items, scope, brand: side, onOpen, onCard, onConversation }: { items: readonly Booking[]; scope: string; brand: boolean; onOpen: (code: string, step?: BookingStep) => void; onCard?: () => void; onConversation?: (code: string) => void }) {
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
              // What is over shows a creator no photo of the host (user decision 2026-12-30).
              const alone = scope === 'past' && !brand;
              const words = brand ? [c.creator.name, c.offer.title] : [c.offer.title, c.brand.name];
              const line = scope === 'now' ? standsAt(c) : when(c, scope === 'upcoming' && g.title !== undefined);
              const card = (
                <PhotoCard
                  key={c.id}
                  shape="large"
                  src={c.offer.cover_url}
                  tag={statusLabel(c.status)}
                  tagState={statusTone(c.status)}
                  tagRight
                  person={alone ? undefined : <Avatar size="chat" name={other.name ?? ''} src={other.image_url ?? undefined} elite={brand && isTop(c.creator.badge)} />}
                  title={words[0] ?? ''}
                  label={[...words, line?.text, statusLabel(c.status)].filter(Boolean).join(', ')}
                  facts={line ? [line] : []}
                  eyebrow={words[1] ?? undefined}
                  onClick={() => onOpen(c.code)}
                />
              );
              if (scope !== 'now') return card;
              const name = words[0] ?? '';
              const step = nextStep(c);
              const act = step && (step === 'card' ? onCard : step === 'open' ? () => onOpen(c.code) : () => onOpen(c.code, step));
              return (
                <div key={c.id} className="flex min-w-0 flex-col gap-2.5">
                  {card}
                  <div className="flex gap-2.5 [&>button]:grow [&>button]:justify-center [&>button]:whitespace-nowrap">
                    {step && act ? <Button size="sm" variant={step === 'rate' ? 'secondary' : 'primary'} aria-label={`${stepWords(c, step)}, ${name}`} onClick={act}>{stepWords(c, step)}</Button> : null}
                    {onConversation && c.stage === 'happening' ? <Button size="sm" variant="secondary" aria-label={`${t('bookings.conversation')}, ${name}`} onClick={() => onConversation(c.code)}>{t('bookings.conversation')}</Button> : null}
                  </div>
                </div>
              );
            })}
          </section>
        ))}
      </div>
  );
}

type Line = { icon: 'calendar' | 'time' | 'gift' | 'send' | 'star'; text: string };

/** Under its day a card needs no more than the time. */
const when = (c: Booking, underItsDay: boolean): Line | null => {
  if (!c.slot) return null;
  if (underItsDay) return { icon: 'time', text: c.slot.any_time ? t('common.anyTime') : formatTime(c.slot.starts_at) };
  return { icon: 'calendar', text: formatSlot(c.slot.starts_at, c.slot.any_time) };
};

/** What there is to know about a booking that is going on. */
const standsAt = (c: Booking): Line | null => {
  if (c.stage === 'gift') return c.gift ? { icon: 'gift', text: c.gift.label } : null;
  if (c.stage === 'happening' && c.checked_in_at) return { icon: 'time', text: t('bookings.checkedInAt', { time: formatTime(c.checked_in_at) }) };
  if (c.stage === 'happening') return when(c, true);
  if (c.stage === 'delivery' && c.delivered_at) return { icon: 'send', text: t('bookings.deliveredOn', { date: formatDay(c.delivered_at) }) };
  if (c.stage === 'delivery' && c.deliver_by && !c.deliver_flexible) return { icon: 'send', text: t(c.my_role === 'brand' ? 'bookings.contentDue' : 'bookings.deliverUntil', { date: formatDay(c.deliver_by) }) };
  if (c.stage === 'completed' && c.rating.closes_at) return { icon: 'star', text: t('bookings.rateUntil', { date: formatDay(c.rating.closes_at) }) };
  return when(c, false);
};

type Step = BookingStep | 'card' | 'open';

const nextStep = (c: Booking): Step | null => {
  const can = (action: string) => (c.available_actions as string[]).includes(action);
  if (can('deliver')) return 'deliver';
  if (can('pass')) return 'card';
  if (c.my_role === 'brand' && c.status === 'delivered') return 'delivery';
  if (can('rate')) return 'rate';
  return ['arrived', 'object', 'give_address', 'gift_sent', 'received', 'close_undelivered'].some(can) ? 'open' : null;
};

const stepWords = (c: Booking, step: Step): string => {
  if (step === 'deliver') return t(c.changes?.open ? 'bookings.resubmit' : 'bookings.deliver');
  if (step === 'delivery') return t('bookings.viewDelivery');
  if (step === 'rate') return t('rating.title');
  if (step === 'card') return t('bookings.showCard');
  return t(c.stage === 'arrival' ? 'bookings.answer' : 'bookings.nextStep');
};
