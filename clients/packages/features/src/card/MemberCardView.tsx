import { t } from '@collabhub/i18n';
import { Icon, MemberPass, QrCode } from '@collabhub/ui';
import type { useCard } from './queries';

type Card = NonNullable<ReturnType<typeof useCard>['data']>;

const since = new Intl.DateTimeFormat('en-GB', { month: 'short', year: 'numeric' });

/** The member's card from their card data, in the chosen finish and shimmer. */
export function MemberCardView({ card, finish, shimmer, compact, dense }: { card: Card; finish?: string; shimmer?: string; compact?: boolean; dense?: boolean }) {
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
      // The member's status; City Elite prints "Elite" (the card already carries the app's name), the crown before it (user decision 2026-12-26).
      badge={
        <span className="ch-caps flex items-center gap-1.5 text-xs font-semibold tracking-widest">
          {card.tier === 'city_elite' ? <Icon name="logo" size="sm" /> : null}
          {card.tier_label}
        </span>
      }
      facts={[
        { label: t('card.number'), value: card.number.replace(/(\d{4})(?=\d)/g, '$1 ') },
        { label: t('card.since'), value: since.format(new Date(card.member_since)) },
      ]}
      // Bare, in the card's ink, low correction and upper case (QR's compact alphanumeric mode): a small, quiet code.
      code={<QrCode bare level="L" value={card.url.toUpperCase()} label={t('card.qrLabel')} className={compact ? 'size-12' : dense ? 'size-16' : 'size-20 landscape:size-24'} />}
    />
  );
}
