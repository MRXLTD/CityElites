import { t } from '@collabhub/i18n';
import { Button, Card, EmptyState, ListRow, Avatar, PageHeader, Pill } from '@collabhub/ui';
import { useCollaborations } from '../bookings/queries';
import { formatSlot } from '../format';
import { useMe } from '../session';

export function HomeScreen({ onOpenBooking, onBrowse, onPass }: { onOpenBooking: (id: number) => void; onBrowse: () => void; onPass: (id: number) => void }) {
  const me = useMe();
  const upcoming = useCollaborations('upcoming');
  const next = upcoming.data?.data[0];
  const first = (me.data?.name ?? '').split(' ')[0] ?? '';

  return (
    <div className="mx-auto max-w-3xl pb-8">
      <PageHeader title={t('home.greeting', { name: first })} />
      <div className="flex flex-col gap-5 px-5">
        <section className="flex flex-col gap-3">
          <h2 className="font-display text-lg font-bold">{t('home.nextBooking')}</h2>
          {next ? (
            <Card tone="glass" padding="none">
              <ListRow
                title={next.offer.title}
                subtitle={`${next.brand.name}${next.slot ? ` · ${formatSlot(next.slot.starts_at)}` : ''}`}
                leading={<Avatar name={next.brand.name} src={next.brand.image_url ?? undefined} />}
                trailing={next.available_actions.includes('pass') ? <Pill tone="accent">{t('home.showPass')}</Pill> : undefined}
                onClick={() => (next.available_actions.includes('pass') ? onPass(next.id) : onOpenBooking(next.id))}
              />
            </Card>
          ) : (
            <Card padding="none">
              <EmptyState
                icon="ticket"
                title={t('home.nothingBooked')}
                body={t('home.nothingBookedBody')}
                action={<Button onClick={onBrowse}>{t('home.browse')}</Button>}
              />
            </Card>
          )}
        </section>
      </div>
    </div>
  );
}
