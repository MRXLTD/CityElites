import { t } from '@collabhub/i18n';
import { Banner, Button, Card, PageHeader, PhotoCard, Pill, Skeleton, TextArea } from '@collabhub/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { unwrap, useApi } from '../api';
import { eligibilityMessages, errorMessage } from '../errors';
import { formatSlot, statusLabel } from '../format';
import { valueLabel } from './DiscoverScreen';
import { useInvitation } from './queries';

export function InvitationScreen({ id, onBack, onBooked }: { id: number; onBack: () => void; onBooked: (collaborationId: number) => void }) {
  const api = useApi();
  const qc = useQueryClient();
  const query = useInvitation(id);
  const [slotId, setSlotId] = useState<number | null>(null);
  const [party, setParty] = useState(1);
  const [locationId, setLocationId] = useState<number | null>(null);
  const [note, setNote] = useState('');

  const request = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/invitations/{offer}/requests', {
          params: { path: { offer: id } },
          body: { slot_id: slotId ?? undefined, party_size: party, note: note || undefined, location_id: locationId ?? undefined },
        }),
      ),
    onSuccess: (c) => {
      void qc.invalidateQueries({ queryKey: ['invitations'] });
      void qc.invalidateQueries({ queryKey: ['invitation', id] });
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
      onBooked(c.id);
    },
  });

  if (query.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (query.isError) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;

  const inv = query.data;
  const slot = inv.slots.find((s) => s.id === slotId);
  const maxParty = slot?.party_size_max ?? inv.guests_allowed + 1;
  const reasons = inv.eligibility ? eligibilityMessages(inv.eligibility.reasons) : [];
  const needsLocation = inv.locations.length > 1;
  const canSubmit = !inv.my_collaboration && (inv.slots.length === 0 || slotId !== null) && (!needsLocation || locationId !== null) && (inv.eligibility?.may_request ?? true);

  return (
    <div className="mx-auto max-w-3xl pb-10">
      <PageHeader title={inv.title} subtitle={inv.brand.name} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col gap-5 px-5">
        <PhotoCard src={inv.cover_url} title={inv.title} eyebrow={`${t('invitation.brandLabel')} ${inv.brand.name}`} className="min-h-80" />

        <Card padding="none" className="divide-y divide-border">
          <Row label={t('invitation.value')} value={valueLabel(inv.payment)} />
          {inv.min_followers ? <Row label={t('invitation.reach')} value={t('invitation.reachValue', { count: inv.min_followers.toLocaleString('en-GB') })} /> : null}
          <Row label={t('invitation.guests')} value={t('invitation.guestsValue', { count: inv.guests_allowed })} />
        </Card>

        {inv.description ? <p className="text-sm leading-relaxed text-fg-muted">{inv.description}</p> : null}

        {inv.eligibility ? (
          <Banner tone={inv.eligibility.eligible ? 'accent' : 'negative'}>
            {inv.eligibility.eligible ? t('invitation.qualifies') : reasons.join(' ')}
            {!inv.eligibility.eligible && inv.eligibility.may_request ? ` ${t('invitation.mayRequest')}` : ''}
          </Banner>
        ) : null}

        {inv.my_collaboration ? (
          <Card tone="glass" className="flex items-center justify-between gap-3">
            <div>
              <p className="text-xs font-semibold uppercase tracking-widest text-fg-muted">{t('invitation.yourRequest')}</p>
              <Pill tone="accent" className="mt-2">
                {statusLabel(inv.my_collaboration.status)}
              </Pill>
            </div>
            <Button variant="secondary" size="sm" onClick={() => onBooked(inv.my_collaboration!.id)}>
              {t('invitation.viewBooking')}
            </Button>
          </Card>
        ) : (
          <>
            <section className="flex flex-col gap-3">
              <h2 className="font-display text-lg font-bold">{t('invitation.chooseDate')}</h2>
              {inv.slots.length === 0 ? <p className="text-sm text-fg-muted">{t('invitation.noSlots')}</p> : null}
              <div className="flex flex-wrap gap-2">
                {inv.slots.map((s) => (
                  <button
                    key={s.id}
                    type="button"
                    aria-pressed={slotId === s.id}
                    disabled={s.remaining === 0}
                    onClick={() => {
                      setSlotId(s.id);
                      setParty(1);
                    }}
                    className="rounded-md bg-surface px-4 py-3 text-left text-sm font-semibold text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base focus-visible:outline-2 disabled:opacity-50 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
                  >
                    <span className="block">{formatSlot(s.starts_at)}</span>
                    <span className="block text-xs font-medium opacity-80">
                      {s.remaining > 0 ? t('discover.spotsLeft', { count: s.remaining }) : t('discover.full')}
                      {s.instant_book ? ` · ${t('discover.instantBook')}` : ''}
                    </span>
                  </button>
                ))}
              </div>
            </section>

            {maxParty > 1 ? (
              <section className="flex items-center gap-3">
                <span className="text-sm font-semibold">{t('invitation.partySize')}</span>
                {Array.from({ length: maxParty }, (_, i) => i + 1).map((n) => (
                  <button
                    key={n}
                    type="button"
                    aria-pressed={party === n}
                    onClick={() => setParty(n)}
                    className="size-10 rounded-pill bg-surface text-sm font-bold text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 aria-pressed:bg-fg aria-pressed:text-bg aria-pressed:ring-0"
                  >
                    {n}
                  </button>
                ))}
              </section>
            ) : null}

            {needsLocation ? (
              <section className="flex flex-col gap-2">
                <h2 className="text-sm font-semibold">{t('invitation.location')}</h2>
                <div className="flex flex-wrap gap-2">
                  {inv.locations.map((l) => (
                    <button
                      key={l.id}
                      type="button"
                      aria-pressed={locationId === l.id}
                      onClick={() => setLocationId(l.id)}
                      className="rounded-pill bg-surface px-4 py-2 text-sm font-semibold text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 aria-pressed:bg-fg aria-pressed:text-bg aria-pressed:ring-0"
                    >
                      {l.city ?? l.address}
                    </button>
                  ))}
                </div>
              </section>
            ) : null}

            <TextArea label={t('invitation.note')} placeholder={t('invitation.notePlaceholder')} maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />
            {request.isError ? <Banner>{errorMessage(request.error)}</Banner> : null}
            <Button size="lg" disabled={!canSubmit || request.isPending} onClick={() => request.mutate()}>
              {request.isPending ? t('invitation.requesting') : t('invitation.request')}
            </Button>
          </>
        )}
      </div>
    </div>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-center justify-between gap-4 px-5 py-4 text-sm">
      <span className="text-fg-muted">{label}</span>
      <span className="font-semibold">{value}</span>
    </div>
  );
}
