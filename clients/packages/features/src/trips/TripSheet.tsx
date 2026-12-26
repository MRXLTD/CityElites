import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, ListRow, Sheet, Skeleton, TextField, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { useCitySearch } from '../account/queries';
import { errorMessage, fieldError } from '../errors';
import { useRemoveTrip, useSaveTrip, type Trip } from './queries';

type City = { id: number; label: string };

const placed = (city: string, country: string | null) => (country ? `${city}, ${country}` : city);

/** A day as the date fields write it, in the member's own time. */
const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60_000).toISOString().slice(0, 10);

/** Add a trip, or change one: where to and which days. */
export function TripSheet({ trip, open, onOpenChange, onSaved }: { trip?: Trip | null; open: boolean; onOpenChange: (open: boolean) => void; onSaved?: (trip: Trip) => void }) {
  const save = useSaveTrip();
  const remove = useRemoveTrip();
  const toast = useToast();
  const [city, setCity] = useState<City | null>(null);
  const [query, setQuery] = useState('');
  const [q, setQ] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const results = useCitySearch(q);
  const { reset } = save;

  useEffect(() => {
    const id = setTimeout(() => setQ(query), 250);
    return () => clearTimeout(id);
  }, [query]);
  useEffect(() => {
    if (!open) return;
    setCity(trip ? { id: trip.city_id, label: placed(trip.city, trip.country) } : null);
    setFrom(trip?.starts_on ?? '');
    setTo(trip?.ends_on ?? '');
    setQuery('');
    setQ('');
    reset();
  }, [open, trip, reset]);

  const submit = () => {
    if (!city || !from || !to) return;
    save
      .mutateAsync({ id: trip?.id, city_id: city.id, starts_on: from, ends_on: to })
      .then((list) => {
        toast.show(t('trips.saved'));
        onOpenChange(false);
        const mine = list.data.find((x) => (trip ? x.id === trip.id : x.starts_on === from && x.ends_on === to));
        if (mine) onSaved?.(mine);
      })
      .catch(() => undefined);
  };
  const problem = save.error && !fieldError(save.error, 'starts_on') && !fieldError(save.error, 'ends_on') ? (fieldError(save.error, 'city_id') ?? errorMessage(save.error)) : null;

  return (
    <Sheet
      open={open}
      onOpenChange={onOpenChange}
      title={t(trip ? 'trips.edit' : 'trips.add')}
      closeLabel={t('common.close')}
      footer={
        <Button size="lg" className="w-full" disabled={!city || !from || !to || save.isPending} onClick={submit}>
          {t('trips.save')}
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {problem ? <Banner>{problem}</Banner> : null}
        {city ? (
          <Card tone="list" padding="none">
            <ListRow
              title={city.label}
              leading={<Icon name="pin" size="sm" className="text-accent" />}
              trailing={
                <Button size="sm" variant="quiet" onClick={() => setCity(null)}>
                  {t('trips.change')}
                </Button>
              }
            />
          </Card>
        ) : (
          <>
            <TextField label={t('trips.where')} icon="pin" type="search" autoComplete="off" value={query} onChange={(e) => setQuery(e.target.value)} />
            {q.trim().length >= 2 ? (
              results.isFetching ? (
                <Skeleton className="h-20 rounded-lg" />
              ) : (results.data?.data.length ?? 0) === 0 ? (
                <p className="px-1 text-sm text-fg-muted">{t('account.noCity')}</p>
              ) : (
                <Card tone="list" padding="none">
                  {results.data!.data.map((c) => (
                    <ListRow
                      key={c.id}
                      title={placed(c.name, c.country)}
                      leading={<Icon name="pin" size="sm" className="text-accent" />}
                      onClick={() => {
                        setCity({ id: c.id, label: placed(c.name, c.country) });
                        setQuery('');
                        setQ('');
                      }}
                    />
                  ))}
                </Card>
              )
            ) : null}
          </>
        )}
        <div className="grid grid-cols-2 gap-3">
          <TextField
            label={t('trips.from')}
            type="date"
            min={trip ? undefined : today()}
            value={from}
            onChange={(e) => {
              setFrom(e.target.value);
              // The last day begins with the first one.
              if (!to || to < e.target.value) setTo(e.target.value);
            }}
            error={fieldError(save.error, 'starts_on')}
          />
          <TextField label={t('trips.to')} type="date" min={from || today()} value={to} onChange={(e) => setTo(e.target.value)} error={fieldError(save.error, 'ends_on')} />
        </div>
        {trip ? (
          <Button
            variant="quiet"
            disabled={remove.isPending}
            onClick={() =>
              remove
                .mutateAsync(trip.id)
                .then(() => {
                  toast.show(t('trips.removed'), 'info');
                  onOpenChange(false);
                })
                .catch((e: unknown) => toast.show(errorMessage(e), 'error'))
            }
          >
            <Icon name="close" size="sm" />
            {t('trips.remove')}
          </Button>
        ) : null}
      </div>
    </Sheet>
  );
}
