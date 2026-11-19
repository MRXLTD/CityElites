import { t } from '@collabhub/i18n';
import { Avatar, MemberPass, QrCode } from '@collabhub/ui';
import { standingLine } from '../format';
import type { useCard } from './queries';

type Card = NonNullable<ReturnType<typeof useCard>['data']>;
type Tier = 'member' | 'insider' | 'icon';

const since = new Intl.DateTimeFormat('en-GB', { month: 'short', year: 'numeric' });

/** The member's card from their card data, in the chosen finish and shimmer. */
export function MemberCardView({ card, finish, shimmer, compact, dense }: { card: Card; finish?: string; shimmer?: string; compact?: boolean; dense?: boolean }) {
  const tier = card.tier as Tier;
  return (
    <MemberPass
      compact={compact}
      dense={dense}
      finish={finish ?? card.finish}
      shimmer={shimmer ?? card.shimmer}
      label={t('card.cardLabel', { name: card.name })}
      brand={t('card.brand')}
      name={card.name}
      handle={card.handle}
      photo={<Avatar name={card.name} src={card.image_url ?? undefined} size={compact ? 'sm' : dense ? 'md' : 'lg'} />}
      badge={<span className="ch-caps text-xs font-semibold tracking-widest">{card.badge ? standingLine(card.badge.tier, 10) : t(`tier.${tier}`)}</span>}
      facts={[
        { label: t('card.number'), value: card.number.replace(/(\d{4})(?=\d)/g, '$1 ') },
        { label: t('card.since'), value: since.format(new Date(card.member_since)) },
      ]}
      // Bare, in the card's ink, low correction and upper case (QR's compact alphanumeric mode): a small, quiet code.
      code={<QrCode bare level="L" value={card.url.toUpperCase()} label={t('card.qrLabel')} className={compact ? 'size-12' : dense ? 'size-16' : 'size-20 landscape:size-24'} />}
    />
  );
}
