import { t } from '@collabhub/i18n';
import { PhotoCard } from '@collabhub/ui';
import { datesLine } from '../format';
import { SaveButton } from '../house/SaveButton';
import { mainFacts, tagOf } from './invitationTag';
import { useSavedBrands, type Invitation } from './queries';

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
