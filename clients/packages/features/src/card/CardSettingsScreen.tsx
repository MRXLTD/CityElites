import { t, type MessageKey } from '@collabhub/i18n';
import { cardFinishes, cardShimmers, cardStatuses, shimmerStatus, statusAllows, type CardShimmer, type CardStatus } from '@collabhub/tokens';
import { Button, Card, CardFinishPicker, Column, Columns, Icon, PageHeader, SegmentedControl, Skeleton, useToast, useWide, type CardFinishGroup } from '@collabhub/ui';
import { useSavePreferences } from '../settings/queries';
import { useMe } from '../session';
import { MemberCardView } from './MemberCardView';
import { useCard } from './queries';

const shimmerLabel: Record<CardShimmer, string> = {
  matte: 'settings.shimmerMatte',
  sheen: 'settings.shimmerSheen',
  holo: 'settings.shimmerHolo',
  glitter: 'settings.shimmerGlitter',
};
const shimmerName = (s: CardShimmer) => t(shimmerLabel[s] as 'settings.shimmerMatte');
const statusName = (s: CardStatus) => t(`tier.${s}`);
const listed = (names: string[]) => (names.length > 1 ? `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]}` : (names[0] ?? ''));

const finishName = (name: string) => t(`finishes.${name}` as MessageKey);

/**
 * Card Settings (from Me): the member card's finish and shimmer, with a live
 * preview. Finishes sit on one strip under the statuses that unlock them;
 * shimmers unlock one per status, so a Member (Matte only) sees no choice.
 */
export function CardSettingsScreen({ onBack, onOpenCard }: { onBack: () => void; onOpenCard: () => void }) {
  const me = useMe();
  const card = useCard();
  const save = useSavePreferences();
  const toast = useToast();
  const wide = useWide();
  const saved = { onSuccess: () => toast.show(t('settings.saved')), onError: () => toast.show(t('errors.unknown'), 'error') };
  const status = (card.data?.tier ?? 'member') as CardStatus;
  // What the card shows: the member's pick while their status allows it.
  const finish = card.data?.unlocked.finishes.includes(me.data?.card_finish ?? '') ? me.data!.card_finish : (card.data?.finish ?? 'standard');
  const shimmer = (card.data?.unlocked.shimmers.includes(me.data?.card_shimmer ?? '') ? me.data!.card_shimmer : (card.data?.shimmer ?? 'matte')) as CardShimmer;
  const next = cardStatuses[cardStatuses.indexOf(status) + 1];
  const groups = Object.fromEntries(
    cardStatuses.map((s): [CardStatus, CardFinishGroup] => [
      s,
      { title: statusName(s), note: s === status ? t('settings.yourStatus') : statusAllows(status, s) ? '' : t('settings.reach', { status: statusName(s) }) },
    ]),
  ) as Record<CardStatus, CardFinishGroup>;
  const nextShimmer = cardShimmers.find((s) => shimmerStatus[s] === next);

  const perks = card.data ? <StatusPerks early={card.data.early_access} /> : null;

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('card.settingsEyebrow')} title={t('card.settingsTitle')} onBack={onBack} backLabel={t('common.back')} />
      <Columns className="px-5 md:px-8">
        <div className={wide ? undefined : 'mx-auto w-full max-w-sm'}>
          {card.data ? <MemberCardView compact card={card.data} finish={finish} shimmer={shimmer} /> : <Skeleton className="aspect-card w-full rounded-member" />}
        </div>

        {wide ? perks : null}
        <Column place="across">
        <section className="flex flex-col gap-2">
          <CardFinishPicker label={t('settings.cardFinish')} value={finish} status={status} groups={groups} nameOf={finishName} onChange={(name) => save.mutate({ card_finish: name }, saved)} />
          {status === 'member' && next ? (
            <p className="px-4 text-sm text-fg-muted">
              {t('settings.memberNext', {
                status: statusName(next),
                finishes: listed(cardFinishes.filter((f) => f.status === next).map((f) => finishName(f.name))),
                shimmer: nextShimmer ? shimmerName(nextShimmer) : '',
              })}
            </p>
          ) : null}
        </section>

        {status === 'member' ? null : (
          <section className="flex flex-col gap-2">
            <h2 className="ch-caps px-4 text-2xs text-fg-muted">{t('settings.cardShimmer')}</h2>
            <Card tone="list" padding="none">
              <div className="p-4">
                <SegmentedControl<CardShimmer>
                  block
                  label={t('settings.cardShimmer')}
                  value={shimmer}
                  onValueChange={(v) => save.mutate({ card_shimmer: v }, saved)}
                  options={cardShimmers.map((s) => ({ value: s, label: shimmerName(s), locked: !statusAllows(status, shimmerStatus[s]) }))}
                />
              </div>
            </Card>
            <p className="px-4 text-sm text-fg-muted">
              {t('settings.shimmerHint')}
              {next && nextShimmer ? ` ${t('settings.shimmerNext', { shimmer: shimmerName(nextShimmer), status: statusName(next) })}` : ''}
            </p>
          </section>
        )}

        {wide ? null : perks}

        <Button size="lg" onClick={onOpenCard}>
          {t('card.open')}
        </Button>
        </Column>
      </Columns>
    </div>
  );
}

/** What a higher status brings; the hours are the club's own rules, set in the admin. */
function StatusPerks({ early }: { early: { status: string; label: string; hours: number }[] }) {
  const perks = [
    ...early.filter((e) => e.hours > 0).map((e) => t('perks.earlyOne', { status: e.label, hours: e.hours })),
    t('perks.waitlist'),
    t('perks.first'),
    t('perks.card'),
  ];
  return (
    <section className="flex flex-col gap-2">
      <h2 className="ch-caps px-4 text-2xs text-fg-muted">{t('perks.title')}</h2>
      <Card tone="list" padding="none">
        <ul className="flex flex-col gap-3 p-4">
          {perks.map((perk) => (
            <li key={perk} className="flex items-start gap-3 text-sm">
              <Icon name="check" size="sm" className="mt-0.5 shrink-0 text-accent" />
              {perk}
            </li>
          ))}
        </ul>
      </Card>
      <p className="px-4 text-sm text-fg-muted">{t('perks.more')}</p>
    </section>
  );
}
