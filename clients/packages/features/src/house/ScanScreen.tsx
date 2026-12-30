import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Column, Columns, PageHeader } from '@collabhub/ui';
import { useCallback, useEffect, useRef, useState } from 'react';
import { CardNumberField } from '../auth/CardNumberField';
import { errorMessage } from '../errors';
import { isCardNumber, slotLine } from '../format';
import { isTop } from '../standing';
import { useCollaboration } from '../bookings/queries';
import { Problem } from '../Problem';
import { useCardLookup, useScan, useWalkIn } from './queries';
import { startScanner } from './scanner';

/** A member card's QR holds the member's profile link: …/MXXXX. */
const memberCodeIn = (text: string): string | null => text.trim().toUpperCase().match(/(?:^|\/)(M[A-HJ-NP-Z]{4})(?:[/?#]|$)/)?.[1] ?? null;

/**
 * Checks visitors in. The creator shows their Member card: the camera reads
 * it (or staff type its card number, checked on the spot), the screen shows
 * whose card it is with today's booking, and staff check them in after
 * comparing the photo. No PIN (user decision 2026-12-18).
 */
export function ScanScreen({ onBack, onOpenProfile }: { onBack: () => void; onOpenProfile?: (code: string) => void }) {
  const scan = useScan();
  const lookup = useCardLookup();
  const walkIn = useWalkIn();
  const video = useRef<HTMLVideoElement>(null);
  const stop = useRef<(() => void) | null>(null);
  const [cameraOn, setCameraOn] = useState(false);
  const [cameraError, setCameraError] = useState(false);
  const [notCard, setNotCard] = useState(false);
  const [number, setNumber] = useState('');
  const [typed, setTyped] = useState(false);
  const numberOk = isCardNumber(number);
  const { mutate: find } = lookup;

  const start = useCallback(async () => {
    if (!video.current) return;
    try {
      const handle = await startScanner(video.current, (text) => {
        const member = memberCodeIn(text);
        if (!member) {
          setNotCard(true);
          return;
        }
        setNotCard(false);
        stop.current?.();
        stop.current = null;
        setCameraOn(false);
        setTyped(false);
        find(member);
      });
      stop.current = handle.stop;
      setCameraOn(true);
      setCameraError(false);
    } catch {
      setCameraError(true);
    }
  }, [find]);

  useEffect(() => () => stop.current?.(), []);

  const again = () => {
    scan.reset();
    lookup.reset();
    walkIn.reset();
    setNumber('');
    setTyped(false);
    setNotCard(false);
  };

  const found = lookup.data;
  const first = found?.member.name.split(' ')[0] ?? '';
  // A walk-in is let in once they have agreed on their own phone; asked again until then.
  const asked = walkIn.data;
  const answer = useCollaboration(asked?.code ?? '', asked && asked.status === 'requested' ? 2500 : undefined).data;
  const guest = answer && asked && answer.code === asked.code ? answer : asked;
  const done = scan.data ?? (guest?.status === 'checked_in' || guest?.status === 'completed' ? guest : undefined);

  if (guest && !done) {
    const refused = guest.status !== 'requested';
    return (
      <div className="mx-auto max-w-6xl pb-10">
        <PageHeader eyebrow={t('scan.eyebrow')} title={t('scan.walkIn')} onBack={onBack} backLabel={t('common.back')} />
        <div className="flex flex-col items-center gap-5 px-5 text-center md:px-8">
          <Card tone="glass" padding="lg" className="flex w-full flex-col items-center gap-4">
            <Avatar name={guest.creator.name ?? ''} size="lg" src={guest.creator.image_url ?? undefined} elite={isTop(guest.creator.badge)} />
            <p className="font-display text-2xl ch-head">{t(refused ? 'scan.saidNo' : 'scan.waitingFor', { name: first })}</p>
            <p className="text-sm text-fg-muted">{refused ? guest.offer.title : t('scan.waitingBody', { name: first })}</p>
          </Card>
          <Button size="lg" variant={refused ? 'primary' : 'secondary'} onClick={again}>{t('scan.another')}</Button>
        </div>
      </div>
    );
  }

  if (done) {
    return (
      <div className="mx-auto max-w-6xl pb-10">
        <PageHeader eyebrow={t('scan.eyebrow')} title={t('scan.title')} onBack={onBack} backLabel={t('common.back')} />
        <div className="flex flex-col items-center gap-5 px-5 md:px-8 text-center">
          <Card tone="glass" padding="lg" className="flex w-full flex-col items-center gap-4">
            <Avatar name={done.creator.name ?? ''} size="lg" src={done.creator.image_url ?? undefined} elite={isTop(done.creator.badge)} />
            <p className="font-display text-2xl ch-head">{t('scan.checkedIn', { name: done.creator.name ?? '' })}</p>
            <p className="text-sm text-fg-muted">{done.offer.title}</p>
          </Card>
          <Button size="lg" onClick={again}>
            {t('scan.another')}
          </Button>
        </div>
      </div>
    );
  }

  if (found) {
    // Nothing is checked in yet: staff compare the face with the photo, then pick the booking.
    return (
      <div className="mx-auto max-w-6xl pb-10">
        <PageHeader eyebrow={t('scan.eyebrow')} title={t('scan.confirmTitle')} onBack={onBack} backLabel={t('common.back')} />
        <Columns gap="close" className="px-5 md:px-8">
          <Card tone="glass" padding="lg" className="flex flex-col items-center gap-3 text-center">
            <Avatar name={found.member.name} size="lg" src={found.member.image_url} elite={isTop(found.member.badge)} />
            <div>
              <p className="font-display text-2xl ch-head">{found.member.name}</p>
              <p className="text-sm text-fg-muted">@{found.member.username}{found.member.badge ? ` · ${found.member.badge.label}` : ''}</p>
            </div>
            <p className="text-sm text-fg-muted">{t('scan.comparePhoto')}</p>
          </Card>
          <Column>
          {scan.isError ? <Banner>{errorMessage(scan.error)}</Banner> : null}
          {walkIn.isError ? <Problem error={walkIn.error} /> : null}
          {found.bookings.length ? (
            <section className="flex flex-col gap-3">
              <h2 className="font-display text-lg ch-head">{t('scan.todayWithYou')}</h2>
              {found.bookings.map((c) => (
                <Card key={c.id} tone="solid" padding="md" className="flex flex-col gap-3">
                  <div>
                    <p className="font-display">{c.offer.title}</p>
                    <p className="text-sm text-fg-muted">{c.slot ? slotLine(c.slot) : ''}{c.party_size > 1 ? ` · ${t('scan.party', { count: c.party_size })}` : ''}</p>
                  </div>
                  <Button size="lg" disabled={scan.isPending} onClick={() => scan.mutate({ collaboration_id: c.id, card: found.member.code, typed })}>
                    {t('scan.checkIn')}
                  </Button>
                </Card>
              ))}
            </section>
          ) : (
            // Nothing for today: their booking of another day, or in as a walk-in (user decision 2026-12-30, picture 8).
            <Banner tone={found.others.length || found.invitations.length ? 'warning' : 'neutral'}>{t(found.others.length || found.invitations.length ? 'scan.notToday' : 'scan.noBookingToday', { name: first })}</Banner>
          )}
          {found.others.length ? (
            <section className="flex flex-col gap-3">
              <h2 className="ch-caps px-1 text-xs text-fg-muted">{t('scan.anotherDay')}</h2>
              <Card tone="list" padding="none">
                {found.others.map((c) => (
                  <div key={c.id} className="flex items-center gap-4 px-4 py-3.5">
                    <div className="min-w-0 flex-1">
                      <p className="font-display">{c.offer.title}</p>
                      <p className="text-sm text-fg-muted">{[c.slot ? slotLine(c.slot) : null, t('scan.movesToday')].filter(Boolean).join('. ')}</p>
                    </div>
                    <Button size="sm" disabled={scan.isPending} onClick={() => scan.mutate({ collaboration_id: c.id, card: found.member.code, typed, today: true })}>{t('scan.checkIn')}</Button>
                  </div>
                ))}
              </Card>
            </section>
          ) : null}
          {found.invitations.length ? (
            <section className="flex flex-col gap-3">
              <h2 className="ch-caps px-1 text-xs text-fg-muted">{t(found.bookings.length || found.others.length ? 'scan.orWalkIn' : 'scan.walkInTo')}</h2>
              <Card tone="list" padding="none">
                {found.invitations.map((i) => (
                  <div key={i.code} className="flex items-center gap-4 px-4 py-3.5">
                    <div className="min-w-0 flex-1">
                      <p className="font-display">{i.title}</p>
                      {i.content_summary ? <p className="truncate text-sm text-fg-muted">{i.content_summary}</p> : null}
                    </div>
                    <Button size="sm" variant="secondary" aria-label={t('scan.walkInOne', { title: i.title })} disabled={walkIn.isPending} onClick={() => walkIn.mutate({ invitation: i.code, card: found.member.code })}>{t('scan.walkIn')}</Button>
                  </div>
                ))}
              </Card>
              <p className="text-center text-sm text-fg-muted">{t('scan.agreesOnPhone', { name: first })}</p>
            </section>
          ) : null}
          <div className="flex gap-3 [&>button]:grow [&>button]:justify-center">
            <Button variant="secondary" onClick={again}>
              {t('scan.another')}
            </Button>
            {onOpenProfile ? (
              <Button variant="secondary" onClick={() => onOpenProfile(found.member.code)}>
                {t('scan.openProfile')}
              </Button>
            ) : null}
          </div>
          </Column>
        </Columns>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('scan.eyebrow')} title={t('scan.title')} onBack={onBack} backLabel={t('common.back')} />
      <Columns gap="close" className="px-5 md:px-8 max-lg:max-w-xl">
        <Column>
        <div className="relative aspect-square overflow-hidden rounded-xl bg-surface-raised">
          <video ref={video} muted className="size-full object-cover" />
          {!cameraOn ? (
            <div className="absolute inset-0 flex items-center justify-center p-5">
              <Button onClick={() => void start()} disabled={lookup.isPending}>
                {t('scan.start')}
              </Button>
            </div>
          ) : null}
        </div>
        {cameraError ? <Banner tone="notice">{t('scan.cameraOff')}</Banner> : null}
        {notCard ? <Banner tone="notice">{t('scan.notCard')}</Banner> : null}
        {lookup.isError ? <Banner>{errorMessage(lookup.error)}</Banner> : null}
        {scan.isError ? <Banner>{errorMessage(scan.error)}</Banner> : null}
        </Column>

        <form
          className="flex flex-col gap-3"
          onSubmit={(e) => {
            e.preventDefault();
            if (numberOk) {
              setTyped(true);
              find(number.replace(/\s+/g, ''));
            }
          }}
        >
          <h2 className="font-display text-lg ch-head">{t('scan.orNumber')}</h2>
          <CardNumberField
            label={t('scan.number')}
            icon="card"
            hint={t('scan.numberHint')}
            value={number}
            onChange={setNumber}
            error={number.replace(/\s+/g, '').length === 8 && !numberOk ? t('scan.numberWrong') : undefined}
          />
          <Button type="submit" size="lg" disabled={!numberOk || lookup.isPending}>
            {t('scan.find')}
          </Button>
        </form>
      </Columns>
    </div>
  );
}
