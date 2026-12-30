import { t } from '@collabhub/i18n';
import { Avatar, Button, CrownBubble, Icon, Sheet, cx, useToast } from '@collabhub/ui';
import { useRef, useState } from 'react';
import { useApi } from '../api';
import { errorMessage } from '../errors';
import { PhotoPicker, type PhotoPickerHandle } from '../photo/PhotoPicker';
import { useReorder } from './useReorder';
import { useAddPhoto, useChangePhoto, useMainPhoto, useOrderPhotos, useRemovePhoto, type useAccount } from './queries';

type Account = NonNullable<ReturnType<typeof useAccount>['data']>;

/**
 * Up to five photos, the main one first (user decisions 2026-12-26). The one
 * that is chosen stands large on a card with itself behind it, blurred and
 * dark; it can be changed, framed again, made the main one or removed; the
 * small ones are held and dragged into another order (U 2026-12-30). In the
 * first setup (`first`) it begins with an empty place, as rounded as the photos (U).
 */
export function PhotosSection({ account, first = false }: { account: Account; first?: boolean }) {
  const photos = account.photos;
  const [chosen, setChosen] = useState<number | null>(null);
  const [removing, setRemoving] = useState(false);
  const [loading, setLoading] = useState(false);
  /** Which photo the picker is for: null = one more. */
  const forPhoto = useRef<number | null>(null);
  const picker = useRef<PhotoPickerHandle>(null);
  const api = useApi();
  const add = useAddPhoto();
  const change = useChangePhoto();
  const main = useMainPhoto();
  const remove = useRemovePhoto();
  const order = useOrderPhotos();
  const toast = useToast();
  const photo = photos.find((p) => p.id === chosen) ?? photos[0];
  const busy = add.isPending || change.isPending || main.isPending || remove.isPending || order.isPending || loading;
  const failed = (e: unknown) => toast.show(errorMessage(e), 'error');
  const reorder = useReorder(photos.map((p) => p.id), (ids) => order.mutate(ids, { onError: (e) => { reorder.reset(); failed(e); } }), busy);

  const pick = (id: number | null) => {
    forPhoto.current = id;
    picker.current?.open();
  };
  /** The whole picture comes from the server, opened at the part that is shown now. */
  const reframe = async () => {
    if (!photo) return;
    forPhoto.current = photo.id;
    setLoading(true);
    const { data } = await api.GET('/account/photos/{photo}/original', { params: { path: { photo: photo.id } }, parseAs: 'blob' }).catch(() => ({ data: undefined }));
    setLoading(false);
    if (data instanceof Blob) picker.current?.reframe(URL.createObjectURL(data), photo.frame);
    else toast.show(t('photo.failed'), 'error');
  };

  return (
    <section className="flex flex-col gap-2">
      {first ? null : <h2 className="ch-caps px-4 text-2xs text-fg-muted">{t('account.photos')}</h2>}
      {first && !photo ? (
        <div className="flex flex-col items-center gap-5 py-2">
          <button type="button" onClick={() => pick(null)} disabled={busy} aria-label={t('setup.choosePhoto')} className="tap flex size-40 items-center justify-center rounded-lg bg-surface text-accent outline-focus ring-1 ring-inset ring-border-strong focus-visible:outline-2">
            <Icon name="plus" />
          </button>
          <Button variant="secondary" size="md" disabled={busy} onClick={() => pick(null)}>{t(busy ? 'account.uploading' : 'setup.choosePhoto')}</Button>
        </div>
      ) : (
      <div className="on-dark relative overflow-hidden rounded-lg bg-surface ring-1 ring-border">
        {photo ? (
          <div aria-hidden="true" className="absolute inset-0">
            <img src={photo.image_url} alt="" className="size-full scale-125 object-cover blur-lg" />
            <div className="absolute inset-0 bg-scrim opacity-50" />
          </div>
        ) : null}
        <div className="relative flex flex-col gap-5 p-5">
          {photo ? (
            <div className="flex items-center gap-4 md:gap-6">
              <span className="relative w-2/5 max-w-48 shrink-0">
                <img src={photo.photo_url} alt={t('profile.photoN', { n: photos.indexOf(photo) + 1 })} className="aspect-square w-full rounded-lg object-cover ring-1 ring-border" />
                {/* A City Elite's crown, as everybody sees it on them (user decision 2026-12-30). */}
                {photo.main && account.user.elite ? <CrownBubble /> : null}
                {photo.main ? <span className="ch-photo-tag ch-caps glass glass-tone-accent absolute bottom-2 left-2 rounded-pill px-2.5 py-1 text-2xs">{t('account.mainPhoto')}</span> : null}
              </span>
              <div className="flex min-w-0 flex-1 flex-col gap-3 md:max-w-xs">
                <Button size="sm" variant="secondary" className="glass justify-center whitespace-nowrap" disabled={busy} onClick={() => pick(photo.id)}>
                  <Icon name="camera" size="sm" />
                  {change.isPending ? t('account.uploading') : t('account.changePhoto')}
                </Button>
                <Button size="sm" variant="secondary" className="glass justify-center whitespace-nowrap" disabled={busy} onClick={() => void reframe()}>
                  <Icon name="image" size="sm" />
                  {t('account.reframe')}
                </Button>
              </div>
            </div>
          ) : (
            <div className="flex items-center gap-4">
              <Avatar name={account.user.display_name} size="lg" elite={account.user.elite} />
              <Button variant="secondary" disabled={busy} onClick={() => pick(null)}><Icon name="plus" size="sm" />{t('account.addPhoto')}</Button>
            </div>
          )}
          {photo ? (
            <ul className="grid grid-cols-5 gap-2 md:max-w-lg md:gap-3">
              {photos.map((p, i) => {
                const { className, ...held } = reorder.bind(p.id, i);
                return (
                <li key={p.id} {...held} className={cx('ch-holds relative', className)}>
                  <button type="button" aria-label={t('profile.photoN', { n: i + 1 })} aria-pressed={p === photo} onClick={() => setChosen(p.id)} className={cx('tap block w-full overflow-hidden rounded-md outline-focus focus-visible:outline-2', p === photo ? 'ring-2 ring-action' : 'ring-1 ring-border')}>
                    <img src={p.image_url} alt="" draggable={false} className="aspect-square w-full object-cover" />
                  </button>
                  {p.main && account.user.elite ? <CrownBubble size="sm" /> : null}
                </li>
                );
              })}
              {photos.length < account.max_photos ? (
                <li>
                  <button type="button" aria-label={t('account.addPhoto')} disabled={busy} onClick={() => pick(null)} className="tap flex aspect-square w-full items-center justify-center rounded-md border border-dashed border-border-strong text-fg outline-focus focus-visible:outline-2">
                    <Icon name="plus" size="sm" />
                  </button>
                </li>
              ) : null}
            </ul>
          ) : null}
          {/* Always there: on the main photo Make main is dim, and the only photo cannot go (user decision 2026-12-30). */}
          {photo && photos.length > 1 ? (
            <div className="flex flex-wrap gap-3">
              <Button size="sm" disabled={busy || photo.main} onClick={() => main.mutate(photo.id, { onError: failed })}>{t('account.makeMain')}</Button>
              <Button size="sm" variant="secondary" className="glass" disabled={busy} onClick={() => setRemoving(true)}>{t('account.removePhoto')}</Button>
            </div>
          ) : null}
        </div>
      </div>
      )}
      {first ? null : <p className="px-4 text-xs text-fg-muted">{t(photos.length > 1 ? 'account.photosHintOrder' : 'account.photosHint', { max: account.max_photos })}</p>}

      <PhotoPicker
        ref={picker}
        kind="profile"
        onPicked={async (file, more) => {
          const id = forPhoto.current;
          if (id === null) setChosen((await add.mutateAsync({ file, ...more })).photos.at(-1)?.id ?? null);
          else await change.mutateAsync({ id, file, ...more });
          if (!first) toast.show(t('account.saved'));
        }}
      />
      <Sheet
        open={removing}
        onOpenChange={setRemoving}
        title={t('account.removeTitle')}
        closeLabel={t('common.close')}
        footer={<Button size="lg" disabled={remove.isPending} onClick={() => photo && remove.mutate(photo.id, { onSuccess: () => { setRemoving(false); setChosen(null); }, onError: failed })}>{t('account.removePhoto')}</Button>}
      >
        {photo ? <img src={photo.photo_url} alt="" className="mx-auto aspect-square w-1/2 rounded-lg object-cover" /> : null}
      </Sheet>
    </section>
  );
}
