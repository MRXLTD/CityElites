import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, Sheet, Switch, TextArea, TextField, cx, useToast } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { shrink } from '../photo/shrink';
import { useAddPicture, useDeliver, useRemovePicture, type useCollaboration } from './queries';

type C = NonNullable<ReturnType<typeof useCollaboration>['data']>;
/** DeliveryItem::MAX. */
const MAX = 10;

/** The brand's own words, agreed on with the booking: the measure for what is handed in. */
function Agreed({ brief }: { brief: string }) {
  return (
    <section className="flex flex-col gap-2">
      <h3 className="ch-caps text-xs text-fg-muted">{t('bookings.agreed')}</h3>
      <p className="text-sm leading-relaxed whitespace-pre-line">{brief}</p>
    </section>
  );
}

/** What was handed in; on the brand's page beside what was agreed on (user decision 2026-12-25). */
export function DeliveryCard({ c }: { c: C }) {
  const [large, setLarge] = useState<number | null>(null);
  const d = c.delivery;
  if (!d) return null;
  const brand = c.my_role === 'brand';
  const pictures = d.pictures.map((p, i) => ({ ...p, name: t('bookings.pictureN', { n: i + 1 }) }));
  const shown = pictures.find((p) => p.id === large);
  const work = (
    <Card padding="md" className="flex flex-col gap-4 text-sm">
      {d.links.length ? (
        <ul className="flex flex-col gap-2">
          {d.links.map((url) => (
            <li key={url}>
              <a href={url} target="_blank" rel="noopener noreferrer" className="flex items-start gap-2 font-display break-all text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
                <Icon name="link" size="sm" className="mt-0.5" />
                {url}
              </a>
            </li>
          ))}
        </ul>
      ) : null}
      {pictures.length ? (
        <ul className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-4">
          {pictures.map((p) => (
            <li key={p.id}>
              <button type="button" onClick={() => setLarge(p.id)} className="tap block w-full rounded-md outline-focus focus-visible:outline-2">
                <img src={p.url} alt={p.name} loading="lazy" className="aspect-square w-full rounded-md object-cover ring-1 ring-border" />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {d.note ? <p className="leading-relaxed whitespace-pre-line">{d.note}</p> : null}
      {d.ad_labelled && brand ? (
        <p className="flex items-center gap-2 text-fg-muted">
          <Icon name="check" size="sm" className="text-accent" />
          {t('bookings.adMarked', { name: c.creator.name ?? '' })}
        </p>
      ) : null}
      {brand && c.status === 'delivered' ? <p className="text-xs text-fg-muted">{c.content_approval ? t('bookings.reviewAd') : t('bookings.reviewReview')}</p> : null}
    </Card>
  );

  return (
    <section aria-labelledby="booking-delivery" className="flex flex-col gap-3">
      <h2 id="booking-delivery" className="ch-caps text-xs text-fg-muted">
        {c.changes?.open ? t('bookings.deliveryPrevious') : t('bookings.delivery')}
        {d.rounds > 1 ? ` · ${t('bookings.deliveryRound', { count: d.rounds })}` : ''}
      </h2>
      {brand && c.offer.brief ? (
        <div className="flex flex-col gap-5">
          {work}
          <Agreed brief={c.offer.brief} />
        </div>
      ) : (
        work
      )}
      <Sheet open={shown !== undefined} onOpenChange={(o) => !o && setLarge(null)} title={shown?.name ?? ''} closeLabel={t('common.close')}>
        {shown ? <img src={shown.url} alt={shown.name} className="mx-auto max-w-full rounded-md" /> : null}
      </Sheet>
    </section>
  );
}

/** Hand in the content: links, pictures, a note, and the tick that it is marked as an ad. */
export function DeliverSheet({ c, open, onOpenChange, onPosted }: { c: C; /** The conversation shows it. */ onPosted?: (c: C) => void; open: boolean; onOpenChange: (open: boolean) => void }) {
  const deliver = useDeliver(c.code);
  const add = useAddPicture(c.code);
  const remove = useRemovePicture(c.code);
  const toast = useToast();
  const chooser = useRef<HTMLInputElement>(null);
  const [links, setLinks] = useState<string[]>(['']);
  const [note, setNote] = useState('');
  const [labelled, setLabelled] = useState(false);
  const [uploading, setUploading] = useState(0);
  const { reset } = deliver;
  const [opened, setOpened] = useState(false);
  useEffect(() => {
    // What was handed in before is there again; a picture that arrives meanwhile changes nothing here.
    if (open && !opened) {
      setLinks(c.delivery?.links.length ? c.delivery.links : ['']);
      setNote(c.delivery?.note ?? '');
      setLabelled(c.delivery?.ad_labelled ?? false);
      reset();
    }
    setOpened(open);
  }, [open, opened, c.delivery, reset]);

  const pictures = c.delivery_draft?.pictures ?? [];
  const max = c.delivery_draft?.max ?? MAX;
  const filled = links.map((l) => l.trim()).filter(Boolean);
  const title = c.changes?.open ? t('bookings.resubmit') : t('bookings.deliver');

  const upload = async (files: File[]) => {
    const some = files.slice(0, max - pictures.length);
    if (!some.length) return;
    setUploading(some.length);
    // One after the other: each answer has the pictures so far.
    for (const file of some) {
      const failed = await shrink(file).then((f) => add.mutateAsync(f)).then(() => null, (e: unknown) => e);
      setUploading((n) => n - 1);
      if (failed) {
        toast.show(errorMessage(failed), 'error');
        break;
      }
    }
    setUploading(0);
  };

  return (
    <Sheet
      open={open}
      onOpenChange={onOpenChange}
      title={title}
      closeLabel={t('common.close')}
      footer={
        <Button
          size="lg"
          className="w-full"
          disabled={deliver.isPending || uploading > 0 || !labelled || (!filled.length && !pictures.length && !note.trim())}
          onClick={() =>
            deliver.mutate(
              { links: filled, note: note.trim() || undefined, ad_labelled: true },
              {
                onSuccess: (next) => {
                  onOpenChange(false);
                  toast.show(t('bookings.delivered'));
                  onPosted?.(next);
                },
              },
            )
          }
        >
          {title}
        </Button>
      }
    >
      <div className="flex flex-col gap-6">
        {c.changes?.open ? <Banner tone="warning">{c.changes.note}</Banner> : null}
        {c.offer.brief ? <Agreed brief={c.offer.brief} /> : null}

        <section className="flex flex-col gap-3">
          <h3 className="ch-caps text-xs text-fg-muted">{t('bookings.links')}</h3>
          {links.map((url, i) => (
            <div key={i} className="flex items-center gap-2">
              <div className="min-w-0 flex-1">
                <TextField
                  label={t('bookings.linkN', { n: i + 1 })}
                  hideLabel
                  icon="link"
                  type="url"
                  inputMode="url"
                  placeholder="https://"
                  value={url}
                  onChange={(e) => setLinks((l) => l.map((x, j) => (j === i ? e.target.value : x)))}
                />
              </div>
              {links.length > 1 ? (
                <Button size="sm" variant="quiet" aria-label={t('bookings.removeLink', { n: i + 1 })} onClick={() => setLinks((l) => l.filter((_, j) => j !== i))}>
                  <Icon name="close" size="sm" />
                </Button>
              ) : null}
            </div>
          ))}
          {links.length < MAX ? (
            <Button size="sm" variant="secondary" className="self-start" onClick={() => setLinks((l) => [...l, ''])}>
              <Icon name="plus" size="sm" />
              {t('bookings.addLink')}
            </Button>
          ) : null}
        </section>

        <section className="flex flex-col gap-3">
          <div>
            <h3 className="ch-caps text-xs text-fg-muted">{t('bookings.pictures')}</h3>
            <p className="mt-1 text-sm text-fg-muted">{t('bookings.picturesHint', { max })}</p>
          </div>
          <input
            ref={chooser}
            type="file"
            multiple
            accept="image/jpeg,image/png,image/webp"
            className="sr-only"
            tabIndex={-1}
            aria-hidden="true"
            onChange={(e) => {
              void upload([...(e.target.files ?? [])]);
              e.target.value = '';
            }}
          />
          <ul className="grid grid-cols-3 gap-2 sm:grid-cols-5">
            {pictures.map((p, i) => (
              <li key={p.id} className="relative">
                <img src={p.url} alt={t('bookings.pictureN', { n: i + 1 })} className="aspect-square w-full rounded-md object-cover ring-1 ring-border" />
                <button
                  type="button"
                  aria-label={t('bookings.removePicture', { n: i + 1 })}
                  disabled={remove.isPending}
                  onClick={() => remove.mutate(p.id, { onError: (e) => toast.show(errorMessage(e), 'error') })}
                  className="tap absolute top-1 right-1 flex size-8 items-center justify-center rounded-round bg-bg text-fg ring-1 ring-border outline-focus focus-visible:outline-2"
                >
                  <Icon name="close" size="sm" />
                </button>
              </li>
            ))}
            {pictures.length < max ? (
              <li>
                <button
                  type="button"
                  disabled={uploading > 0}
                  onClick={() => chooser.current?.click()}
                  className={cx('tap flex aspect-square w-full flex-col items-center justify-center gap-2 rounded-md bg-surface p-2 text-center text-xs text-fg-muted ring-1 ring-border outline-focus focus-visible:outline-2', uploading > 0 && 'animate-pulse')}
                >
                  <Icon name={uploading > 0 ? 'time' : 'plus'} className="text-accent" />
                  {uploading > 0 ? t('bookings.addingPictures') : t('bookings.addPictures')}
                </button>
              </li>
            ) : null}
          </ul>
        </section>

        <TextArea label={t('bookings.deliverNote')} value={note} onChange={(e) => setNote(e.target.value)} rows={3} />
        <div className="flex items-center gap-4 rounded-md bg-surface px-4 py-3.5 ring-1 ring-inset ring-border">
          <label htmlFor="ad-labelled" className="min-w-0 flex-1">
            <span className="block font-display text-base">{t('bookings.adTick')}</span>
            <span className="mt-0.5 block text-sm text-fg-muted">{t('bookings.adTickHint')}</span>
          </label>
          <Switch id="ad-labelled" label={t('bookings.adTick')} checked={labelled} onCheckedChange={setLabelled} />
        </div>
        {deliver.isError ? <Banner>{errorMessage(deliver.error)}</Banner> : null}
      </div>
    </Sheet>
  );
}
