import { t } from '@collabhub/i18n';
import type { IconName, PhotoCardProps } from '@collabhub/ui';
import { datesLine, statusLabel, statusTone } from '../format';
import { rewardsLine } from '../rewards';
import type { Invitation } from './queries';

const WEEK = 7 * 86400_000;

/** Every date is taken: one may still wait for a place. */
const isFull = (inv: Invitation) => inv.slots.length > 0 && inv.slots.every((s) => s.remaining <= 0);

/** One word on the photo: what matters most about it. Every invitation has one (user decision 2026-12-31). */
export function tagOf(inv: Invitation): Pick<PhotoCardProps, 'tag' | 'tagIcon' | 'tagState'> {
  const mine = inv.my_collaboration;
  // Asked or booked already, or been there: how that stands.
  if (mine && (inv.ask === 'open' || inv.ask === 'over')) return { tag: statusLabel(mine.status), tagState: statusTone(mine.status) };
  if (inv.eligibility && !inv.eligibility.eligible) return inv.eligibility.may_request ? { tag: t('discover.byRequest'), tagState: 'warning' } : { tag: t('discover.byInvitation'), tagState: 'neutral' };
  if (isFull(inv)) return { tag: t('discover.waitlistTag'), tagState: 'warning' };
  if (inv.early) return { tag: t('discover.earlyTag'), tagState: 'accent' };
  if (inv.slots.some((s) => s.instant_book && s.remaining > 0)) return { tag: t('discover.instantTag'), tagIcon: 'time', tagState: 'positive' };
  if (inv.created_at && Date.now() - new Date(inv.created_at).getTime() < WEEK) return { tag: t('discover.newBadge'), tagState: 'brand' };
  // In the member's own accent; nothing to take while it has no date or isn't open to them yet.
  return inv.slots.length && !inv.opens_at ? { tag: t('discover.availableTag'), tagState: 'accent' } : {};
}

/** What matters most, with its icon: the dates, the places left, what they receive. */
export function mainFacts(inv: Invitation, small = false): { icon: IconName; text: string }[] {
  const left = inv.slots.reduce((n, s) => n + s.remaining, 0);
  const dates = datesLine(inv.slots, small);
  return [
    ...(dates ? [{ icon: 'calendar' as const, text: dates }] : []),
    // Only when they are about to be gone; once they are, the tag says Waitlist.
    ...(small || left < 1 || left > 3 ? [] : [{ icon: 'users' as const, text: t('discover.spotsLeft', { count: left }) }]),
    ...(small ? [] : [{ icon: 'gift' as const, text: rewardsLine(inv.rewards) }]),
  ];
}
