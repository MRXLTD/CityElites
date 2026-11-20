import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, ListRow, PageHeader, TextField } from '@collabhub/ui';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useCollaborations } from '../bookings/queries';
import { errorMessage } from '../errors';
import { formatSlot } from '../format';
import { useScan } from './queries';
import { startScanner } from './scanner';

/** A member card's QR holds the member's profile link: …/MXXXX. */
export const memberCodeIn = (text: string): string | null => text.trim().match(/(?:^|\/)(M[A-HJ-NP-Z]{4})(?:[/?#]|$)/)?.[1] ?? null;

/**
 * Checks visitors in: camera QR first, PIN as the fallback. A member card's
 * QR opens that member's profile instead. Host mode will reuse this screen.
 */
export function ScanScreen({ onBack, onOpenProfile }: { onBack: () => void; onOpenProfile?: (code: string) => void }) {
  const scan = useScan();
  const arrivals = useCollaborations('today');
  const video = useRef<HTMLVideoElement>(null);
  const stop = useRef<(() => void) | null>(null);
  const [cameraOn, setCameraOn] = useState(false);
  const [cameraError, setCameraError] = useState(false);
  const [pin, setPin] = useState('');
  const [picked, setPicked] = useState<number | null>(null);
  const { mutate, isPending, reset } = scan;

  const submit = useCallback((code: string, id?: number) => mutate({ code, collaboration_id: id }), [mutate]);

  const start = useCallback(async () => {
    if (!video.current) return;
    try {
      const handle = await startScanner(video.current, (code) => {
        const member = memberCodeIn(code);
        if (member && onOpenProfile) {
          stop.current?.();
          onOpenProfile(member);
        } else {
          submit(code);
        }
      });
      stop.current = handle.stop;
      setCameraOn(true);
      setCameraError(false);
    } catch {
      setCameraError(true);
    }
  }, [submit, onOpenProfile]);

  useEffect(() => () => stop.current?.(), []);

  const done = scan.data;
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
          <Button
            size="lg"
            onClick={() => {
              reset();
              setPin('');
              setPicked(null);
            }}
          >
            {t('scan.another')}
          </Button>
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
              <Button onClick={() => void start()}>{t('scan.start')}</Button>
            </div>
          ) : null}
        </div>
        {cameraError ? <Banner tone="accent">{t('scan.cameraOff')}</Banner> : null}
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
          <Button size="lg" disabled={pin.length !== 4 || picked === null || isPending} onClick={() => picked !== null && submit(pin, picked)}>
            {t('scan.checkIn')}
          </Button>
        </section>
      </div>
    </div>
  );
}
