import { t } from '@collabhub/i18n';
import { Banner, Button, Sheet, TextField, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { Problem } from '../Problem';
import { slotFields, slotInputs } from '../format';
import { InstantBook, InstantFor } from './InstantBook';
import { useUpdateSlot, type HouseInvitation, type InstantStatus } from './queries';

type Slot = HouseInvitation['slots'][number];

/** Edit one date. Its day and time are fixed once someone is booked or waiting; places and Instant Book never are. */
export function EditSlotSheet({ slot, onClose }: { slot: Slot | null; onClose: () => void }) {
  const update = useUpdateSlot();
  const toast = useToast();
  const [day, setDay] = useState('');
  const [at, setAt] = useState('');
  const [capacity, setCapacity] = useState('1');
  const [instant, setInstant] = useState(false);
  const [instantFor, setInstantFor] = useState<string | null>(null);
  const { reset } = update;

  useEffect(() => {
    if (!slot) return;
    const f = slotInputs(slot.starts_at, slot.any_time);
    setDay(f.day);
    setAt(f.at);
    setCapacity(String(slot.capacity));
    setInstant(slot.instant_book);
    setInstantFor(slot.instant_status);
    reset();
  }, [slot, reset]);

  const taken = slot ? slot.held + slot.pending > 0 : false;
  const save = () =>
    slot &&
    update.mutate(
      {
        id: slot.id,
        // An untouched moment goes back exactly as it was.
        ...(taken ? { starts_at: slot.any_time ? slot.starts_at.slice(0, 10) : slot.starts_at, any_time: slot.any_time } : slotFields(day, at)),
        capacity: Number(capacity) || 1,
        party_size_max: slot.party_size_max,
        instant_book: instant,
        instant_status: instant ? (instantFor as InstantStatus) : null,
      },
      { onSuccess: () => { toast.show(t('builder.saved')); onClose(); } },
    );

  return (
    <Sheet
      open={slot !== null}
      onOpenChange={(o) => !o && onClose()}
      title={t('invitations.editDate')}
      closeLabel={t('common.close')}
      footer={<Button size="lg" className="w-full" disabled={!day || update.isPending} onClick={save}>{t('account.save')}</Button>}
    >
      <div className="flex flex-col gap-4">
        {update.error ? <Problem error={update.error} /> : null}
        {taken ? <Banner tone="accent">{t('invitations.dateFixed')}</Banner> : null}
        <TextField label={t('builder.date')} icon="calendar" type="date" value={day} disabled={taken} onChange={(e) => setDay(e.target.value)} />
        <TextField label={t('builder.time')} hint={t('builder.timeHint')} icon="time" type="time" value={at} disabled={taken} onChange={(e) => setAt(e.target.value)} />
        <TextField label={t('builder.places')} icon="user" type="number" min={Math.max(1, slot?.held ?? 1)} value={capacity} onChange={(e) => setCapacity(e.target.value)} />
        {/* A place for tonight is always booked at once. */}
        {slot?.tonight ? null : (
          <>
            <div className="text-sm font-display">
              <InstantBook id="instant-edit" checked={instant} onChange={setInstant} />
            </div>
            <InstantFor on={instant} value={instantFor} onChange={setInstantFor} />
          </>
        )}
      </div>
    </Sheet>
  );
}
