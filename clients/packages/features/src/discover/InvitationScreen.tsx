import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, PageHeader, Pill, Sheet, Skeleton, TextArea, Cover, useToast } from '@collabhub/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { unwrap, useApi } from '../api';
import { eligibilityMessages, errorMessage } from '../errors';
import { formatSlot, formatTime, reuseLabel, shortCount, statusLabel, statusTone } from '../format';
import { ExtraCard, RewardsList } from '../rewards';
import { ReportSheet } from '../trust/ReportSheet';
import { useInvitation } from './queries';
import { Similar } from './Similar';

/**
 * One invitation and the request form. `sheet` renders it as the drawer that
 * opens over Discover/Home (the original apply sheet); otherwise a page.
 */
export function InvitationScreen({ code, onBack, onBooked, sheet, onOpenBrand, onOpenOther }: { code: string; onBack: () => void; onBooked: (collaborationCode: string) => void; sheet?: boolean; onOpenBrand?: (username: string) => void; /** Another invitation, from "You might also like". */ onOpenOther?: (code: string) => void }) {
  const api = useApi();
  const toast = useToast();
  const qc = useQueryClient();
  const query = useInvitation(code);
  const [slotId, setSlotId] = useState<number | null>(null);
  const [party, setParty] = useState(1);
  const [locationId, setLocationId] = useState<number | null>(null);
  const [note, setNote] = useState('');
  const [reporting, setReporting] = useState(false);

  // A single date is chosen for you (user decision 2026-12-19).
  const chosen = slotId ?? (query.data?.slots.length === 1 ? query.data.slots[0]!.id : null);
  const slot = query.data?.slots.find((s) => s.id === chosen);

  const request = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/invitations/{offer}/requests', {
          params: { path: { offer: code } },
          // A place for tonight is at one address.
          body: { slot_id: chosen ?? undefined, party_size: party, note: note || undefined, location_id: slot?.location_id ?? locationId ?? undefined },
        }),
      ),
    onSuccess: (c) => {
      void qc.invalidateQueries({ queryKey: ['invitations'] });
      void qc.invalidateQueries({ queryKey: ['invitation', code] });
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
      toast.show(t(c.status === 'confirmed' ? 'invitation.booked' : c.status === 'waitlisted' ? 'invitation.waitlisted' : 'invitation.requested'));
      onBooked(c.code);
    },
  });

  const wrap = (title: string, body: React.ReactNode, footer?: React.ReactNode) =>
    sheet ? (
      <Sheet open onOpenChange={(o) => !o && onBack()} title={title} closeLabel={t('common.close')} bare footer={footer}>
        {body}
      </Sheet>
    ) : (
      <div className="mx-auto max-w-6xl pb-10">
        {body}
        {footer ? <div className="px-5 md:px-8">{footer}</div> : null}
      </div>
    );

  if (query.isPending) return wrap(t('app.loading'), <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>);
  if (query.isError) return wrap(t('app.loading'), <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>);

  const inv = query.data;
  const maxParty = slot?.party_size_max ?? inv.guests_allowed + 1;
  const reasons = inv.eligibility ? eligibilityMessages(inv.eligibility.reasons, inv.min_status) : [];
  const needsLocation = inv.locations.length > 1 && !slot?.location_id;
  const may = !inv.opens_at && (inv.eligibility?.may_request ?? true);
  const canSubmit = (!inv.my_collaboration || inv.may_repeat) && slot !== undefined && (!needsLocation || locationId !== null) && may;
  // A full date has a waitlist; some are booked at once.
  const waits = slot?.remaining === 0;
  const atOnce = slot?.instant_book === true && !waits;
  const full = inv.slots.length > 0 && inv.slots.every((s) => s.remaining === 0);
  const over = ['declined', 'expired'].includes(inv.my_collaboration?.status ?? '');

  const cta = inv.my_collaboration && !inv.may_repeat ? undefined : (
    <Button size="lg" disabled={!canSubmit || request.isPending} onClick={() => request.mutate()}>
      {request.isPending ? t(atOnce ? 'invitation.booking' : 'invitation.requesting') : t(waits ? 'invitation.waitlist' : atOnce ? 'invitation.book' : 'invitation.request')}
    </Button>
  );

  return wrap(
    inv.title,
    <>
      {sheet ? (
        <div className="-mx-5 -mt-12 mb-5">
          <Cover src={inv.cover_url} images={inv.images} label={inv.title} photoLabel={(n) => t('discover.photoN', { n })} muted={inv.eligibility ? !inv.eligibility.eligible : false} flush />
          <div className="px-5 pt-5">
            <button type="button" disabled={!onOpenBrand} onClick={() => onOpenBrand?.(inv.brand.username)} className="ch-caps mb-2 inline-flex items-center gap-2 text-xs text-accent outline-focus focus-visible:outline-2">
              {inv.brand.name}
              {onOpenBrand ? <Icon name="chevron" size="sm" /> : null}
            </button>
            <h2 className="font-display text-3xl ch-head leading-tight tracking-tight">{inv.title}</h2>
          </div>
        </div>
      ) : (
        <PageHeader title={inv.title} eyebrow={inv.brand.name} onBack={onBack} backLabel={t('common.back')} />
      )}
      <div className={sheet ? 'flex flex-col gap-5' : 'flex flex-col gap-5 px-5 md:px-8'}>
        {sheet ? null : <Cover src={inv.cover_url} images={inv.images} label={inv.title} photoLabel={(n) => t('discover.photoN', { n })} muted={inv.eligibility ? !inv.eligibility.eligible : false} />}

        {/* Order (user decision 2026-12-19): eligibility, description, reach and guests, what you receive. */}
        {/* Red only when they cannot even ask (user decision 2026-12-26); whoever the brand invited need not fit. */}
        {inv.my_collaboration?.by_brand && !over ? (
          <Banner tone="accent">{t('invitation.invitedYou', { brand: inv.brand.name })}</Banner>
        ) : inv.eligibility ? (
          <Banner tone={inv.eligibility.eligible ? 'accent' : inv.eligibility.may_request ? 'warning' : 'negative'}>
            {inv.eligibility.eligible ? (inv.opens_at ? t('invitation.opensAt', { date: formatSlot(inv.opens_at) }) : t('invitation.qualifies')) : reasons.join(' ')}
            {inv.eligibility.eligible && inv.early ? ` ${t('invitation.early')}` : ''}
            {!inv.eligibility.eligible && inv.eligibility.may_request ? ` ${t('invitation.mayRequest')}` : ''}
          </Banner>
        ) : null}

        {inv.description ? <p className="text-base leading-relaxed text-fg-muted">{inv.description}</p> : null}

        {/* All a creator needs to know before asking (user decision 2026-12-25). */}
        {inv.brief ? (
          <section className="flex flex-col gap-2">
            <h2 className="ch-caps text-xs text-fg-muted">{t('invitation.brief')}</h2>
            <p className="leading-relaxed whitespace-pre-line">{inv.brief}</p>
          </section>
        ) : null}

        {inv.collaboration_type || inv.locations.length ? (
          <Card tone="list" padding="none">
            {inv.collaboration_type ? <Row label={t('invitation.type')} value={t(`builder.${TYPES[inv.collaboration_type as Type]}`)} hint={t(`invitation.typeHint.${inv.collaboration_type as Type}`)} /> : null}
            {inv.locations.length === 1 ? <Row label={t('invitation.where')} value={inv.locations[0]!.address} href={`https://www.openstreetmap.org/?mlat=${inv.locations[0]!.lat}&mlon=${inv.locations[0]!.lng}#map=17/${inv.locations[0]!.lat}/${inv.locations[0]!.lng}`} /> : null}
            {inv.collaboration_type !== 'attendance' ? (
              <>
                <Row label={t('bookings.deliverWithin')} value={t('bookings.deliverDays', { count: inv.deliver_days })} />
                <Row label={t('bookings.reuse')} value={reuseLabel(inv.content_reuse, false)} />
              </>
            ) : null}
            {inv.min_status ? <Row label={t('invitation.openTo')} value={inv.min_status.label} /> : null}
            {inv.min_followers ? <Row label={t('invitation.reach')} value={t('invitation.reachValue', { count: shortCount(inv.min_followers) })} /> : null}
            {inv.guests_allowed > 0 ? <Row label={t('invitation.guests')} value={t('invitation.guestsValue', { count: inv.guests_allowed })} /> : null}
          </Card>
        ) : null}

        <RewardsList rewards={inv.rewards} brand={inv.brand.name} />
        {inv.extra ? <ExtraCard extra={inv.extra} /> : null}

        {inv.may_repeat ? <Banner tone="accent">{t('invitation.beenThere')}</Banner> : null}
        {inv.my_collaboration && !inv.may_repeat ? (
          <Card tone="glass" className="flex items-center justify-between gap-3">
            <div>
              <p className="ch-caps text-xs text-fg-muted">{t('invitation.yourRequest')}</p>
              <Pill state={statusTone(inv.my_collaboration.status)} className="mt-2">
                {statusLabel(inv.my_collaboration.status)}
              </Pill>
            </div>
            <Button variant="secondary" size="sm" onClick={() => onBooked(inv.my_collaboration!.code)}>
              {t('invitation.viewBooking')}
            </Button>
          </Card>
        ) : (
          <>
            <section className="flex flex-col gap-3">
              <h2 className="font-display text-xl ch-head tracking-tight">{t('invitation.chooseDate')}</h2>
              {inv.slots.length === 0 ? <p className="text-sm text-fg-muted">{t('invitation.noSlots')}</p> : null}
              <div className="flex flex-wrap gap-2">
                {inv.slots.map((s) => (
                  <button
                    key={s.id}
                    type="button"
                    aria-pressed={chosen === s.id}
                    onClick={() => {
                      setSlotId(s.id);
                      setParty(1);
                    }}
                    className="rounded-md bg-transparent px-4 py-3 text-left font-display text-sm text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base focus-visible:outline-2 disabled:opacity-50 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
                  >
                    <span className="block">{s.tonight ? `${t('invitation.tonight')} · ${formatTime(s.starts_at)}` : formatSlot(s.starts_at, s.any_time)}</span>
                    <span className="block text-xs font-medium opacity-80">
                      {[
                        s.remaining > 0 ? t('discover.spotsLeft', { count: s.remaining }) : t('discover.full'),
                        s.instant_book && !s.tonight ? t('discover.instantBook') : null,
                        s.location_id && inv.locations.length > 1 ? inv.locations.find((l) => l.id === s.location_id)?.label : null,
                      ]
                        .filter(Boolean)
                        .join(' · ')}
                    </span>
                  </button>
                ))}
              </div>
              {waits || atOnce ? <p className="text-sm text-fg-muted">{t(waits ? 'invitation.waitlistHint' : 'invitation.bookHint')}</p> : null}
            </section>

            {maxParty > 1 ? (
              // Additional guests, 0 to the number allowed; the party is you plus them.
              <section className="flex flex-wrap items-center gap-3">
                <span className="text-sm font-display">{t('invitation.partySize')}</span>
                {Array.from({ length: maxParty }, (_, i) => i + 1).map((n) => (
                  <button
                    key={n}
                    type="button"
                    aria-pressed={party === n}
                    onClick={() => setParty(n)}
                    className="size-10 rounded-round bg-transparent font-display text-base text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
                  >
                    {n - 1}
                  </button>
                ))}
              </section>
            ) : null}

            {needsLocation ? (
              <section className="flex flex-col gap-2">
                <h2 className="text-sm font-display">{t('invitation.location')}</h2>
                <div className="flex flex-wrap gap-2">
                  {inv.locations.map((l) => (
                    <button
                      key={l.id}
                      type="button"
                      aria-pressed={locationId === l.id}
                      onClick={() => setLocationId(l.id)}
                      className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-xs text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
                    >
                      {l.label}
                    </button>
                  ))}
                </div>
              </section>
            ) : null}

            <TextArea label={t('invitation.note')} placeholder={t('invitation.notePlaceholder')} maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />
            {request.isError ? <Banner>{errorMessage(request.error)}</Banner> : null}
          </>
        )}
        {(full || over) && onOpenOther ? <Similar code={code} onOpen={onOpenOther} /> : null}
        <button type="button" onClick={() => setReporting(true)} className="self-start text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
          {t('report.invitation')}
        </button>
      </div>
      <ReportSheet open={reporting} onOpenChange={setReporting} subject={{ kind: 'invitation', code }} title={t('report.invitation')} name={inv.brand.name} />
    </>,
    cta,
  );
}

function Row({ label, value, hint, href }: { label: string; value: string; hint?: string; href?: string }) {
  return (
    <div className="flex items-center justify-between gap-4 px-4 py-3.5 text-sm">
      <span className="shrink-0 text-fg-muted">{label}</span>
      <span className="text-right">
        {href ? (
          <a href={href} target="_blank" rel="noopener noreferrer" title={t('bookings.openMap')} className="font-display text-base text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
            {value}
          </a>
        ) : (
          <span className="font-display text-base text-fg">{value}</span>
        )}
        {hint ? <span className="block text-xs text-fg-muted">{hint}</span> : null}
      </span>
    </div>
  );
}

type Type = 'review' | 'advertisement' | 'attendance';
const TYPES = { review: 'typeReview', advertisement: 'typeAd', attendance: 'typeAttendance' } as const;
