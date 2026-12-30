import { t } from '@collabhub/i18n';
import { PhotoCard, type IconName, type PhotoCardProps } from '@collabhub/ui';
import { datesLine } from '../format';
import { SaveButton } from '../house/SaveButton';
import { rewardsLine } from '../rewards';
import { useSavedBrands, type Invitation } from './queries';

const WEEK = 7 * 86400_000;

/** Still to be had today, booked at once. */
export const isTonight = (inv: Invitation) => inv.slots.some((s) => s.tonight && s.remaining > 0 && new Date(s.starts_at).getTime() > Date.now());

/** One word on the photo: what matters most about it. */
function tagOf(inv: Invitation): Pick<PhotoCardProps, 'tag' | 'tagIcon' | 'tagTone' | 'tagState'> {
  if (inv.eligibility && !inv.eligibility.eligible) return inv.eligibility.may_request ? { tag: t('discover.byRequest'), tagState: 'warning' } : { tag: t('discover.byInvitation'), tagState: 'neutral' };
  if (isTonight(inv)) return { tag: t('discover.tonightTag') };
  if (inv.early) return { tag: t('discover.earlyTag') };
  if (inv.slots.some((s) => s.instant_book && s.remaining > 0)) return { tag: t('discover.instantTag'), tagIcon: 'time', tagState: 'positive' };
  return inv.created_at && Date.now() - new Date(inv.created_at).getTime() < WEEK ? { tag: t('discover.newBadge'), tagState: 'brand' } : {};
}

/** An invitation as a creator meets it: large in Discover, tall on Home and wherever several stand in a row. The heart keeps its brand. */
export function InvitationCard({ inv, onOpen, shape = 'tall', km, className }: { inv: Invitation; onOpen: () => void; shape?: 'wide' | 'tall'; /** How far away it is. */ km?: number | null; className?: string }) {
  const saved = useSavedBrands().data;
  const tall = shape === 'tall';
  const left = inv.slots.reduce((n, s) => n + s.remaining, 0);
  const dates = datesLine(inv.slots, tall);
  const facts: { icon: IconName; text: string }[] = [
    ...(dates ? [{ icon: 'calendar' as const, text: dates }] : []),
    ...(tall ? [] : [{ icon: 'gift' as const, text: rewardsLine(inv.rewards) }]),
    // Only when they are about to be gone.
    ...(tall || !inv.slots.length || left > 3 ? [] : [{ icon: 'users' as const, text: left > 0 ? t('discover.spotsLeft', { count: left }) : t('discover.full') }]),
  ];
  const { username, name } = inv.brand;
  // On a narrow card a long name is cut off, never the distance.
  const far = km === undefined || km === null ? null : t('discover.distance', { km: km < 10 ? km.toFixed(1) : Math.round(km) });
  return (
    <PhotoCard
      className={className}
      shape={shape}
      images={inv.images}
      src={inv.cover_url}
      muted={inv.eligibility ? !inv.eligibility.eligible : false}
      {...tagOf(inv)}
      photoLabel={(n) => t('discover.photoN', { n })}
      title={inv.title}
      label={[inv.title, name, dates].filter(Boolean).join(', ')}
      eyebrow={(tall ? [far, name] : [name, far]).filter(Boolean).join(' · ')}
      facts={facts}
      corner={username ? <SaveButton brand username={username} name={name ?? ''} saved={!!saved?.some((b) => b.username === username)} size="photo" /> : undefined}
      onClick={onOpen}
    />
  );
}
