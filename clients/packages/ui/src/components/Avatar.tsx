import { cx } from '../cx';

export interface AvatarProps {
  /** Used for the image alt text and for the initials fallback. */
  name: string;
  src?: string;
  size?: 'sm' | 'md' | 'lg';
  /** A City Elite member: a ring in the accent and the logo's crown in a bubble at the top right, everywhere (user decisions 2026-12-23). */
  elite?: boolean;
  className?: string;
}

/** Always a full circle, in every theme; the ring takes no extra room. */
const sizes = {
  sm: 'size-12 text-sm',
  md: 'size-16 text-lg',
  lg: 'size-28 text-3xl md:size-36 md:text-4xl',
} as const;

const bubbles = { sm: 'size-5', md: 'size-6', lg: 'size-9 md:size-11' } as const;
const crowns = { sm: 'size-3', md: 'size-3.5', lg: 'size-6 md:size-7' } as const;

const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() ?? '')
    .join('');

function Photo({ name, src, className }: Pick<AvatarProps, 'name' | 'src' | 'className'>) {
  return src ? (
    <img src={src} alt={name} className={cx('shrink-0 rounded-round object-cover ring-1 ring-border', className)} />
  ) : (
    <span
      role="img"
      aria-label={name}
      className={cx('inline-flex shrink-0 items-center justify-center rounded-round bg-surface-raised font-display ch-head text-fg ring-1 ring-border', className)}
    >
      {initials(name)}
    </span>
  );
}

export function Avatar({ name, src, size = 'md', elite, className }: AvatarProps) {
  if (!elite) return <Photo name={name} src={src} className={cx(sizes[size], className)} />;
  return (
    <span data-elite="" className={cx('relative inline-flex shrink-0 rounded-round border-2 border-accent p-0.5', sizes[size], className)}>
      <Photo name={name} src={src} className="size-full" />
      <span aria-hidden="true" className={cx('absolute -right-0.5 -top-0.5 flex items-center justify-center rounded-round bg-accent text-bg ring-2 ring-bg', bubbles[size])}>
        <span className={cx('ch-mark-icon', crowns[size])} />
      </span>
    </span>
  );
}
