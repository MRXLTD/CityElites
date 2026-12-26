import { t } from '@collabhub/i18n';
import { Card, Icon, ListRow, PhotoDots, Sheet, Strip } from '@collabhub/ui';
import { useEffect, useState } from 'react';

export type ProfilePhoto = { image_url: string; photo_url: string };

/** The photos large, as rounded squares, to swipe through; it opens at the one that was tapped (user decisions 2026-12-26). */
export function PhotoGallery({ open, onOpenChange, photos, start, name }: { open: boolean; onOpenChange: (open: boolean) => void; photos: ProfilePhoto[]; start: number; name: string }) {
  const [index, setIndex] = useState(start);
  const last = photos.length - 1;
  useEffect(() => {
    if (!open) return;
    setIndex(start);
    const keys = (e: KeyboardEvent) => {
      const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
      if (step) setIndex((i) => Math.min(last, Math.max(0, i + step)));
    };
    window.addEventListener('keydown', keys);
    return () => window.removeEventListener('keydown', keys);
  }, [open, start, last]);

  return (
    <Sheet open={open} onOpenChange={onOpenChange} title={name} closeLabel={t('common.close')}>
      <div className="mx-auto flex max-w-lg flex-col gap-3">
        <Strip pull label={t('profile.photos', { name })} index={Math.min(index, last)} onIndex={setIndex} className="cursor-grab active:cursor-grabbing">
          {photos.map((p, i) => (
            <img key={p.photo_url} src={p.photo_url} alt={photos.length > 1 ? t('profile.photoN', { n: i + 1 }) : t('profile.viewPhoto', { name })} draggable={false} className="aspect-square w-full rounded-xl object-cover" />
          ))}
        </Strip>
        <PhotoDots photos={photos.map((p) => p.photo_url)} index={index} onIndex={setIndex} photoLabel={(n) => t('profile.photoN', { n })} />
      </div>
    </Sheet>
  );
}

/** Your own photo asks first: look at it, or go where photos are changed. */
export function OwnPhotoSheet({ open, onOpenChange, onView, onChange }: { open: boolean; onOpenChange: (open: boolean) => void; onView: () => void; onChange: () => void }) {
  return (
    <Sheet open={open} onOpenChange={onOpenChange} title={t('account.photo')} closeLabel={t('common.close')}>
      <Card tone="list" padding="none">
        <ListRow title={t('profile.view')} leading={<Icon name="image" size="sm" className="text-accent" />} onClick={onView} />
        <ListRow title={t('account.changePhoto')} leading={<Icon name="camera" size="sm" className="text-accent" />} onClick={onChange} />
      </Card>
    </Sheet>
  );
}
