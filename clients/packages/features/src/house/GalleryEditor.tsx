import { t } from '@collabhub/i18n';
import { Cover, Icon, cx } from '@collabhub/ui';
import { useRef, useState } from 'react';
import { useReorder } from '../account/useReorder';
import { PhotoPicker, type PhotoPickerHandle } from '../photo/PhotoPicker';
import { useStageCover } from './queries';

export interface GalleryItem {
  /** A photo the invitation has, or a token from POST /house/covers. */
  key: string;
  url: string;
}

const MAX_PHOTOS = 5;

/**
 * An invitation's photos, one to five: the chosen one large, all of them small
 * below it, held and dragged into another order; the first is the cover (user
 * decision 2026-12-30). Reports the new order; the screen decides when to save it.
 */
export function GalleryEditor({ items, onChange, busy }: { items: GalleryItem[]; onChange: (next: GalleryItem[]) => void; busy?: boolean }) {
  const picker = useRef<PhotoPickerHandle>(null);
  const stage = useStageCover();
  const [chosen, setChosen] = useState<string | null>(null);
  const working = busy || stage.isPending;
  const shown = items.find((i) => i.key === chosen) ?? items[0];
  const n = shown ? items.indexOf(shown) + 1 : 0;
  const reorder = useReorder(items.map((i) => i.key), (keys) => onChange(keys.map((k) => items.find((i) => i.key === k)!)), !!working);
  const round = 'glass flex size-10 items-center justify-center rounded-round text-fg outline-focus focus-visible:outline-2 disabled:opacity-50';

  return (
    <div className="flex flex-col gap-3">
      {shown ? (
        <div className="relative">
          <Cover src={shown.url} alt={t('builder.photoN', { n })} />
          {n === 1 ? <span className="ch-photo-tag ch-caps glass pointer-events-none absolute bottom-3 left-3 rounded-pill px-2.5 py-1 text-2xs text-fg">{t('builder.coverTag')}</span> : null}
          <span className="on-dark absolute top-3 right-3 flex gap-2">
            {n > 1 ? (
              <button type="button" disabled={working} aria-label={`${t('builder.makeCover')} (${t('builder.photoN', { n })})`} title={t('builder.makeCover')} onClick={() => onChange([shown, ...items.filter((i) => i !== shown)])} className={round}>
                <Icon name="star" size="sm" />
              </button>
            ) : null}
            {items.length > 1 ? (
              <button type="button" disabled={working} aria-label={`${t('builder.removePhoto')} (${t('builder.photoN', { n })})`} title={t('builder.removePhoto')} onClick={() => onChange(items.filter((i) => i !== shown))} className={round}>
                <Icon name="close" size="sm" />
              </button>
            ) : null}
          </span>
        </div>
      ) : (
        <button
          type="button"
          onClick={() => picker.current?.open()}
          className="tap flex aspect-cover w-full flex-col items-center justify-center gap-2 rounded-lg bg-surface text-fg-muted ring-1 ring-border-strong ring-inset outline-focus focus-visible:outline-2"
        >
          <Icon name="plus" />
          <span className="ch-caps text-xs text-fg">{t('builder.addCover')}</span>
          <span className="text-xs">{t('builder.coverHint')}</span>
        </button>
      )}

      {items.length > 0 ? (
        <>
          <ul className="grid grid-cols-5 gap-2 md:gap-3">
            {items.map((item, i) => {
              const { className, ...held } = reorder.bind(item.key, i);
              return (
                <li key={item.key} {...held} className={cx('ch-holds', className)}>
                  <button type="button" aria-label={t('builder.photoN', { n: i + 1 })} aria-pressed={item === shown} onClick={() => setChosen(item.key)} className={cx('tap block w-full overflow-hidden rounded-md outline-focus focus-visible:outline-2', item === shown ? 'ring-2 ring-action' : 'ring-1 ring-border')}>
                    <img src={item.url} alt="" draggable={false} className="aspect-square w-full object-cover" />
                  </button>
                </li>
              );
            })}
            {items.length < MAX_PHOTOS ? (
              <li>
                <button type="button" disabled={working} aria-label={t('builder.addPhoto')} onClick={() => picker.current?.open()} className="tap flex aspect-square w-full items-center justify-center rounded-md border border-dashed border-border-strong text-fg outline-focus focus-visible:outline-2 disabled:opacity-50">
                  <Icon name="plus" size="sm" />
                </button>
              </li>
            ) : null}
          </ul>
          {items.length > 1 ? <p className="px-1 text-sm text-fg-muted">{t('builder.photosOrder')}</p> : null}
        </>
      ) : null}

      <PhotoPicker
        ref={picker}
        kind="cover"
        busy={working}
        onPicked={(file) => stage.mutateAsync(file).then((r) => { setChosen(r.cover); onChange([...items, { key: r.cover, url: r.url }]); })}
      />
    </div>
  );
}
