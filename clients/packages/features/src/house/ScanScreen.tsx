import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, ListRow, PageHeader, TextField } from '@collabhub/ui';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useCollaborations } from '../bookings/queries';
import { errorMessage } from '../errors';
import { formatSlot, standingLine } from '../format';
import { useCardLookup, useScan } from './queries';
import { startScanner } from './scanner';

/** A member card's QR holds the member's profile link: …/MXXXX. */
export const memberCodeIn = (text: string): string | null => text.trim().toUpperCase().match(/(?:^|\/)(M[A-HJ-NP-Z]{4})(?:[/?#]|$)/)?.[1] ?? null;

/**
 * Checks visitors in. The creator shows their Member card: the camera reads
 * it, the screen shows whose card it is with today's booking, and staff check
 * them in after comparing the photo. Typing the creator's PIN for a booking is
 * the fallback. Host mode will reuse this screen.
 */
export function ScanScreen({ onBack, onOpenProfile }: { onBack: () => void; onOpenProfile?: (code: string) => void }) {
  const scan = useScan();
  const lookup = useCardLookup();
  const arrivals = useCollaborations('today');
  const video = useRef<HTMLVideoElement>(null);
  const stop = useRef<(() => void) | null>(null);
  const [cameraOn, setCameraOn] = useState(false);
  const [cameraError, setCameraError] = useState(false);
  const [notCard, setNotCard] = useState(false);
  const [pin, setPin] = useState('');
  const [picked, setPicked] = useState<number | null>(null);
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
    setPin('');
    setPicked(null);
    setNotCard(false);
  };

  const done = scan.data;
  const found = lookup.data;
  const people = arrivals.data?.data ?? [];

  if (done) {
    return (
      <div className="mx-auto max-w-md pb-10">
        <PageHeader title={t('scan.title')} onBack={onBack} backLabel={t('common.back')} />
        <div className="flex flex-col items-center gap-5 px-5 md:px-8 text-center">
          <Card tone="glass" padding="lg" className="flex w-full flex-col items-center gap-4">
            <Avatar name={done.creator.name ?? ''} size="lg" src={done.creator.image_url ?? undefined} />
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
      <div className="mx-auto max-w-md pb-10">
        <PageHeader title={t('scan.confirmTitle')} onBack={onBack} backLabel={t('common.back')} />
        <div className="flex flex-col gap-5 px-5 md:px-8">
          <Card tone="glass" padding="lg" className="flex flex-col items-center gap-3 text-center">
            <Avatar name={found.member.name} size="lg" src={found.member.image_url} />
            <div>
              <p className="font-display text-2xl ch-head">{found.member.name}</p>
              <p className="text-sm text-fg-muted">@{found.member.username}{found.member.badge ? ` · ${standingLine(found.member.badge.tier, 10)}` : ''}</p>
            </div>
            <p className="text-sm text-fg-muted">{t('scan.comparePhoto')}</p>
          </Card>
          {scan.isError ? <Banner>{errorMessage(scan.error)}</Banner> : null}
          {found.bookings.length === 0 ? (
            <Banner tone="accent">{t('scan.noBookingToday', { name: found.member.name })}</Banner>
          ) : (
            <section className="flex flex-col gap-3">
              <h2 className="font-display text-lg ch-head">{t('scan.todayWithYou')}</h2>
              {found.bookings.map((c) => (
                <Card key={c.id} tone="solid" padding="md" className="flex flex-col gap-3">
                  <div>
                    <p className="font-display">{c.offer.title}</p>
                    <p className="text-sm text-fg-muted">{c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : ''}{c.party_size > 1 ? ` · ${t('scan.party', { count: c.party_size })}` : ''}</p>
                  </div>
                  <Button size="lg" disabled={scan.isPending} onClick={() => scan.mutate({ collaboration_id: c.id, card: found.member.code })}>
                    {t('scan.checkIn')}
                  </Button>
                </Card>
              ))}
            </section>
          )}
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
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-md pb-10">
      <PageHeader title={t('scan.title')} subtitle={t('scan.hint')} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col gap-5 px-5 md:px-8">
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
        {cameraError ? <Banner tone="accent">{t('scan.cameraOff')}</Banner> : null}
        {notCard ? <Banner tone="accent">{t('scan.notCard')}</Banner> : null}
        {lookup.isError ? <Banner>{errorMessage(lookup.error)}</Banner> : null}
        {scan.isError ? <Banner>{errorMessage(scan.error)}</Banner> : null}

        <section className="flex flex-col gap-3">
          <h2 className="font-display text-lg ch-head">{t('scan.orPin')}</h2>
          {people.length === 0 ? <p className="text-sm text-fg-muted">{t('scan.noArrivals')}</p> : null}
          <Card tone="list" padding="none">
            {people.map((c) => (
              <ListRow
                key={c.id}
                title={c.creator.name ?? ''}
                subtitle={`${c.offer.title}${c.slot ? ` · ${formatSlot(c.slot.starts_at, c.slot.any_time)}` : ''}`}
                leading={<Avatar name={c.creator.name ?? ''} size="sm" src={c.creator.image_url ?? undefined} />}
                trailing={picked === c.id ? <span className="text-xs text-accent">✓</span> : undefined}
                onClick={() => setPicked(c.id)}
              />
            ))}
          </Card>
          <TextField label={t('scan.pin')} icon="lock" inputMode="numeric" maxLength={4} autoComplete="one-time-code" value={pin} onChange={(e) => setPin(e.target.value.replace(/\D/g, ''))} />
          <Button size="lg" disabled={pin.length !== 4 || picked === null || scan.isPending} onClick={() => picked !== null && scan.mutate({ collaboration_id: picked, code: pin })}>
            {t('scan.checkIn')}
          </Button>
        </section>
      </div>
    </div>
  );
}
