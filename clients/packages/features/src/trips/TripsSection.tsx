import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, ListRow, Skeleton } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { formatDays } from '../format';
import { useTrips, type Trip } from './queries';
import { TripSheet } from './TripSheet';

/** The trips ahead of a creator, to add to and to change (user decision 2026-12-25). */
export function TripsSection() {
  const trips = useTrips();
  const [editing, setEditing] = useState<Trip | null>(null);
  const [open, setOpen] = useState(false);
  if (trips.isPending) return <Skeleton className="h-14 rounded-lg" />;
  if (trips.isError) return <Banner>{errorMessage(trips.error)}</Banner>;
  const { data, max } = trips.data;

  return (
    <div className="flex flex-col gap-4">
      {data.length ? (
        <Card tone="list" padding="none">
          {data.map((x) => (
            <ListRow
              key={x.id}
              title={x.city}
              subtitle={x.country ?? undefined}
              detail={formatDays(x.starts_on, x.ends_on)}
              leading={<Icon name="pin" size="sm" className="text-accent" />}
              trailing={<Icon name="pencil" size="sm" label={t('trips.editOf', { city: x.city })} className="text-fg-muted" />}
              onClick={() => {
                setEditing(x);
                setOpen(true);
              }}
            />
          ))}
        </Card>
      ) : (
        <p className="text-sm text-fg-muted">{t('trips.none')}</p>
      )}
      {data.length < max ? (
        <Button
          variant="secondary"
          className="self-start"
          onClick={() => {
            setEditing(null);
            setOpen(true);
          }}
        >
          <Icon name="plus" size="sm" />
          {t('trips.add')}
        </Button>
      ) : (
        <p className="text-sm text-fg-muted">{t('trips.full', { max })}</p>
      )}
      <TripSheet trip={editing} open={open} onOpenChange={setOpen} />
    </div>
  );
}
