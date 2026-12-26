import { t } from '@collabhub/i18n';
import { Button, Icon, Sheet, TextField, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { slotFields, slotInputs } from '../format';
import { Problem } from '../Problem';
import { Chips } from './Chips';
import { useHouseOptions, useOfferTonight, type HouseInvitation } from './queries';

/** The next full hour, an hour from now at the least; the last one of the day in the evening. */
function soon(): string {
  const at = new Date(Date.now() + 2 * 3600_000);
  if (at.getDate() !== new Date().getDate()) return '23:00';
  at.setMinutes(0);
  return slotInputs(at.toISOString()).at;
}

/**
 * Places for later today, booked at once; eligible creators nearby are told
 * (user decision 2026-12-25). Not there for a brand whose plan leaves it out.
 */
export function TonightCard({ inv }: { inv: HouseInvitation }) {
  const has = useHouseOptions().data?.plan.tonight ?? true;
  const offer = useOfferTonight(inv.code);
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [at, setAt] = useState('');
  const [places, setPlaces] = useState('2');
  const [where, setWhere] = useState<number | null>(null);
  const { reset } = offer;
  useEffect(() => {
    if (!open) return;
    setAt(soon());
    setWhere(inv.locations.length === 1 ? (inv.locations[0]?.id ?? null) : null);
    reset();
  }, [open, inv.locations, reset]);
  if (!has) return null;

  const send = () =>
    offer
      .mutateAsync({ starts_at: slotFields(slotInputs(new Date().toISOString()).day, at).starts_at, capacity: Math.max(1, Number(places) || 1), location_id: where ?? undefined })
      .then(({ told }) => {
        setOpen(false);
        toast.show(told === 0 ? t('invitations.toldNone') : told === 1 ? t('invitations.toldOne') : t('invitations.told', { count: told }));
      })
      .catch(() => undefined);

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="tap flex items-center gap-4 rounded-lg bg-surface p-4 text-left ring-1 ring-border outline-focus transition-colors transition-base hover:bg-surface-raised focus-visible:outline-2"
      >
        <span className="flex size-10 shrink-0 items-center justify-center rounded-round bg-surface-raised text-accent">
          <Icon name="moon" size="sm" />
        </span>
        <span className="min-w-0 flex-1">
          <span className="block font-display text-lg">{t('invitations.offerTonight')}</span>
          <span className="block text-sm text-fg-muted">{t('invitations.offerTonightHint')}</span>
        </span>
        <Icon name="chevron" size="sm" className="text-fg-muted" />
      </button>
      <Sheet
        open={open}
        onOpenChange={setOpen}
        title={t('invitations.offerTonight')}
        closeLabel={t('common.close')}
        footer={
          <Button size="lg" className="w-full" disabled={!at || where === null || offer.isPending} onClick={send}>
            {t('invitations.offerTonightSend')}
          </Button>
        }
      >
        <div className="flex flex-col gap-5">
          <p className="text-sm text-fg-muted">{t('invitations.offerTonightBody')}</p>
          {offer.error ? <Problem error={offer.error} /> : null}
          <div className="grid grid-cols-2 gap-3">
            <TextField label={t('builder.time')} icon="time" type="time" value={at} onChange={(e) => setAt(e.target.value)} />
            <TextField label={t('invitations.offerTonightPlaces')} icon="user" type="number" min={1} max={20} value={places} onChange={(e) => setPlaces(e.target.value)} />
          </div>
          {inv.locations.length > 1 ? (
            <div className="flex flex-col gap-2">
              <span className="ch-caps text-2xs text-fg-muted">{t('invitation.location')}</span>
              <Chips items={inv.locations.map((l) => ({ value: l.id, label: l.label }))} selected={where === null ? [] : [where]} onToggle={setWhere} />
            </div>
          ) : null}
        </div>
      </Sheet>
    </>
  );
}
