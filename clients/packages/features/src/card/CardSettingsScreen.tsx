import { t } from '@collabhub/i18n';
import { Button, Card, CardFinishPicker, PageHeader, SegmentedControl, Skeleton, useToast } from '@collabhub/ui';
import { useSavePreferences } from '../settings/queries';
import { useMe } from '../session';
import { MemberCardView } from './MemberCardView';
import { useCard } from './queries';

type Shimmer = 'sheen' | 'holo' | 'glitter' | 'matte';

/** Card Settings (from Me): the member card's finish and shimmer, with a live preview. */
export function CardSettingsScreen({ onBack, onOpenCard }: { onBack: () => void; onOpenCard: () => void }) {
  const me = useMe();
  const card = useCard();
  const save = useSavePreferences();
  const toast = useToast();
  const saved = { onSuccess: () => toast.show(t('settings.saved')), onError: () => toast.show(t('errors.unknown'), 'error') };
  const finish = me.data?.card_finish ?? 'lime';
  const shimmer = (me.data?.card_shimmer ?? 'sheen') as Shimmer;

  return (
    <div className="mx-auto max-w-2xl pb-10">
      <PageHeader title={t('card.settingsTitle')} onBack={onBack} backLabel={t('me.title')} />
      <div className="flex flex-col gap-8 px-4 md:px-8">
        <div className="mx-auto w-full max-w-sm">
          {card.data ? <MemberCardView compact card={card.data} finish={finish} shimmer={shimmer} /> : <Skeleton className="aspect-card w-full rounded-member" />}
        </div>

        <section className="flex flex-col gap-2">
          <h2 className="ch-caps px-4 text-2xs text-fg-muted">{t('settings.cardFinish')}</h2>
          <Card tone="list" padding="none">
            <div className="p-4">
              <CardFinishPicker label={t('settings.cardFinish')} value={finish} onChange={(name) => save.mutate({ card_finish: name }, saved)} />
            </div>
          </Card>
        </section>

        <section className="flex flex-col gap-2">
          <h2 className="ch-caps px-4 text-2xs text-fg-muted">{t('settings.cardShimmer')}</h2>
          <Card tone="list" padding="none">
            <div className="p-4">
              <SegmentedControl<Shimmer>
                block
                label={t('settings.cardShimmer')}
                value={shimmer}
                onValueChange={(v) => save.mutate({ card_shimmer: v }, saved)}
                options={[
                  { value: 'sheen', label: t('settings.shimmerSheen') },
                  { value: 'holo', label: t('settings.shimmerHolo') },
                  { value: 'glitter', label: t('settings.shimmerGlitter') },
                  { value: 'matte', label: t('settings.shimmerMatte') },
                ]}
              />
            </div>
          </Card>
        </section>

        <Button size="lg" onClick={onOpenCard}>
          {t('card.open')}
        </Button>
      </div>
    </div>
  );
}
