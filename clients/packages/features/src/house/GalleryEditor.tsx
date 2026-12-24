import { t } from '@collabhub/i18n';
import { Cover, Icon, cx } from '@collabhub/ui';
import { useRef } from 'react';
import { PhotoPicker, type PhotoPickerHandle } from '../photo/PhotoPicker';
import { useStageCover } from './queries';

export interface GalleryItem {
  /** A photo the invitation has, or a token from POST /house/covers. */
  key: string;
  url: string;
}

const MAX_PHOTOS = 5;

/**
 * An invitation's photos, one to five: the first is the cover. Add (framed
 * 16:9 in the cropper), make any photo the cover, or remove one (never the
 * last). Reports the new order; the screen decides when to save it.
 */
export function GalleryEditor({ items, onChange, busy }: { items: GalleryItem[]; onChange: (next: GalleryItem[]) => void; busy?: boolean }) {
  const picker = useRef<PhotoPickerHandle>(null);
  const stage = useStageCover();
  const full = items.length >= MAX_PHOTOS;
  const working = busy || stage.isPending;

  return (
    <div className="flex flex-col gap-3">
      {items[0] ? (
        <div className="relative">
          <Cover src={items[0].url} alt={t('builder.cover')} />
          <span className="ch-caps glass pointer-events-none absolute top-3 left-3 rounded-pill px-2.5 py-1 text-2xs text-fg">{t('builder.coverTag')}</span>
        </div>
      ) : (
        <button
          type="button"
          onClick={() => picker.current?.open()}
          className="tap flex aspect-video w-full flex-col items-center justify-center gap-2 rounded-lg bg-surface text-fg-muted ring-1 ring-border-strong ring-inset outline-focus focus-visible:outline-2 lg:aspect-21/9"
        >
          <Icon name="plus" />
          <span className="ch-caps text-xs text-fg">{t('builder.addCover')}</span>
          <span className="text-xs">{t('builder.coverHint')}</span>
        </button>
      )}

      {items.length > 0 ? (
        <ul className="grid grid-cols-3 gap-2 md:grid-cols-5 md:gap-3">
          {items.map((item, i) => (
            <li key={item.key} className={cx('relative overflow-hidden rounded-md ring-1', i === 0 ? 'ring-accent' : 'ring-border')}>
              <img src={item.url} alt={t('builder.photoN', { n: i + 1 })} className="aspect-video w-full object-cover" />
              <span className="absolute inset-x-1 bottom-1 flex justify-between gap-1">
                {i > 0 ? (
                  <button
                    type="button"
                    disabled={working}
                    aria-label={`${t('builder.makeCover')} (${t('builder.photoN', { n: i + 1 })})`}
                    title={t('builder.makeCover')}
                    onClick={() => onChange([item, ...items.filter((_, j) => j !== i)])}
                    className="glass flex size-8 items-center justify-center rounded-round text-fg outline-focus focus-visible:outline-2 disabled:opacity-50"
                  >
                    <Icon name="star" size="sm" />
                  </button>
                ) : (
                  <span />
                )}
                {items.length > 1 ? (
                  <button
                    type="button"
                    disabled={working}
                    aria-label={`${t('builder.removePhoto')} (${t('builder.photoN', { n: i + 1 })})`}
                    title={t('builder.removePhoto')}
                    onClick={() => onChange(items.filter((_, j) => j !== i))}
                    className="glass flex size-8 items-center justify-center rounded-round text-fg outline-focus focus-visible:outline-2 disabled:opacity-50"
                  >
                    <Icon name="close" size="sm" />
                  </button>
                ) : null}
              </span>
            </li>
          ))}
          {full ? null : (
            <li>
              <button
                type="button"
                disabled={working}
                onClick={() => picker.current?.open()}
                className="tap flex aspect-video w-full flex-col items-center justify-center gap-1 rounded-md bg-surface text-fg-muted ring-1 ring-border-strong ring-inset outline-focus focus-visible:outline-2 disabled:opacity-50"
              >
                <Icon name="plus" size="sm" />
                <span className="ch-caps text-2xs">{t('builder.addPhoto')}</span>
              </button>
            </li>
          )}
        </ul>
      ) : null}
      <p className="text-xs text-fg-muted">
        {t('builder.photosHint')} {items.length > 0 ? `· ${t('builder.photosCount', { count: items.length })}` : ''}
      </p>

      <PhotoPicker
        ref={picker}
        kind="cover"
        busy={working}
        onPicked={(file) => stage.mutateAsync(file).then((r) => onChange([...items, { key: r.cover, url: r.url }]))}
      />
    </div>
  );
}
