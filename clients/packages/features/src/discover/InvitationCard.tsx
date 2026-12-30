import { t } from '@collabhub/i18n';
import { PhotoCard, type IconName, type PhotoCardProps } from '@collabhub/ui';
import { datesLine } from '../format';
import { SaveButton } from '../house/SaveButton';
import { rewardsLine } from '../rewards';
import { useSavedBrands, type Invitation } from './queries';

const WEEK = 7 * 86400_000;

/** One word on the photo: what matters most about it. */
export function tagOf(inv: Invitation): Pick<PhotoCardProps, 'tag' | 'tagIcon' | 'tagState'> {
  if (inv.eligibility && !inv.eligibility.eligible) return inv.eligibility.may_request ? { tag: t('discover.byRequest'), tagState: 'warning' } : { tag: t('discover.byInvitation'), tagState: 'neutral' };
  if (inv.early) return { tag: t('discover.earlyTag') };
  if (inv.slots.some((s) => s.instant_book && s.remaining > 0)) return { tag: t('discover.instantTag'), tagIcon: 'time', tagState: 'positive' };
  return inv.created_at && Date.now() - new Date(inv.created_at).getTime() < WEEK ? { tag: t('discover.newBadge'), tagState: 'brand' } : {};
}

/** What matters most, with its icon: the dates, the places left, what they receive. */
export function mainFacts(inv: Invitation, small = false): { icon: IconName; text: string }[] {
  const left = inv.slots.reduce((n, s) => n + s.remaining, 0);
  const dates = datesLine(inv.slots, small);
  return [
    ...(dates ? [{ icon: 'calendar' as const, text: dates }] : []),
    // Only when they are about to be gone.
    ...(small || !inv.slots.length || left > 3 ? [] : [{ icon: 'users' as const, text: left > 0 ? t('discover.spotsLeft', { count: left }) : t('discover.full') }]),
    ...(small ? [] : [{ icon: 'gift' as const, text: rewardsLine(inv.rewards) }]),
  ];
}

/** An invitation as a creator meets it: large or small in Discover; in a row to swipe it shows its first photo alone. The heart keeps its brand. */
export function InvitationCard({ inv, onOpen, shape = 'small', km, className }: { inv: Invitation; onOpen: () => void; shape?: 'large' | 'small' | 'swipe'; /** How far away it is. */ km?: number | null; className?: string }) {
  const saved = useSavedBrands().data;
  const small = shape === 'small';
  const dates = datesLine(inv.slots, small);
  const { username, name } = inv.brand;
  // Nobody goes anywhere: that is said in place of how far it is (user decision 2026-12-30).
  const far = inv.remote ? t('locations.remote') : km === undefined || km === null ? null : t('discover.distance', { km: km < 10 ? km.toFixed(1) : Math.round(km) });
  return (
    <PhotoCard
      className={className}
      shape={small ? 'small' : 'large'}
      images={inv.images}
      src={inv.cover_url}
      muted={inv.eligibility ? !inv.eligibility.eligible : false}
      {...tagOf(inv)}
      title={inv.title}
      label={[inv.title, name, dates].filter(Boolean).join(', ')}
      eyebrow={(small ? [name] : [name, far]).filter(Boolean).join(' · ')}
      facts={[...mainFacts(inv, small), ...(small && far ? [{ icon: inv.remote ? 'route' as const : 'pin' as const, text: far }] : [])].slice(0, shape === 'swipe' ? 1 : undefined)}
      corner={username ? <SaveButton brand username={username} name={name ?? ''} saved={!!saved?.some((b) => b.username === username)} size="photo" /> : undefined}
      onClick={onOpen}
    />
  );
}
