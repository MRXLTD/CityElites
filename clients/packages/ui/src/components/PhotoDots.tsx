import { cx } from '../cx';

export interface PhotoDotsProps {
  photos: string[];
  index: number;
  onIndex: (index: number) => void;
  /** Names each button, for example "Photo 2". */
  photoLabel: (n: number) => string;
  /**
   * `dots` under a photo; small round ones in a narrow strip of glass on a large one: `photos` stand at its
   * side, `previews` lie along its foot (user decisions 2026-12-26). A tap beside one counts too.
   */
  kind?: 'dots' | 'photos' | 'previews';
  className?: string;
}

/** Which of several photos is open, and a way to each; nothing for a single one. */
export function PhotoDots({ photos, index, onIndex, photoLabel, kind = 'dots', className }: PhotoDotsProps) {
  if (photos.length < 2) return null;
  const small = kind !== 'dots';
  return (
    <div className={cx('pointer-events-auto flex', small ? 'glass rounded-round p-0.5 ring-1 ring-border' : 'justify-center', kind === 'photos' && 'flex-col', className)}>
      {photos.map((src, i) => (
        <button
          key={src}
          type="button"
          aria-label={photoLabel(i + 1)}
          aria-current={i === index ? 'true' : undefined}
          onClick={() => onIndex(i)}
          className={cx(
            'tap flex items-center justify-center rounded-round outline-focus focus-visible:outline-2',
            small ? 'relative size-7 before:absolute' : 'h-7 min-w-6',
            kind === 'photos' && 'before:-inset-x-2 before:inset-y-0',
            kind === 'previews' && 'before:-inset-y-2 before:inset-x-0',
          )}
        >
          {small ? (
            <img src={src} alt="" draggable={false} className={cx('size-5.5 rounded-round object-cover transition-opacity transition-base', i === index ? 'ring-2 ring-on-photo' : 'opacity-70')} />
          ) : (
            <span aria-hidden="true" className={cx('block h-1.5 rounded-round transition-all transition-base', i === index ? 'w-5 bg-fg' : 'w-1.5 bg-fg/40')} />
          )}
        </button>
      ))}
    </div>
  );
}
