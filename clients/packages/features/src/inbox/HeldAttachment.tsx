import { t } from '@collabhub/i18n';
import { Icon, cx } from '@collabhub/ui';
import { useCallback } from 'react';

/** What goes along with the next message: a picture as itself, in a bubble's shape (user decision 2026-12-30), anything else by its name. */
export function HeldAttachment({ file, name, onRemove, className }: { file: File | null; name: string; onRemove: () => void; className?: string }) {
  const show = useCallback((img: HTMLImageElement | null) => {
    if (!img || !file) return;
    const url = URL.createObjectURL(file);
    img.src = url;
    return () => URL.revokeObjectURL(url);
  }, [file]);
  const remove = (
    <button type="button" onClick={onRemove} aria-label={t('inbox.removeAttachment')} className="tap flex size-8 shrink-0 items-center justify-center rounded-round bg-surface-raised text-fg ring-1 ring-border outline-focus focus-visible:outline-2">
      <Icon name="close" size="sm" />
    </button>
  );
  return file?.type.startsWith('image/') ? (
    <div className={cx('flex items-start gap-2', className)}>
      <img ref={show} alt={t('inbox.heldPhoto')} className="ch-held-photo rounded-lg rounded-bl-sm ring-1 ring-border" />
      {remove}
    </div>
  ) : (
    <div className={cx('flex items-center justify-between gap-3 rounded-md bg-surface py-1.5 pr-2 pl-4 text-sm ring-1 ring-border', className)}>
      <span className="min-w-0 truncate">{t('inbox.attached')}: {name}</span>
      {remove}
    </div>
  );
}
