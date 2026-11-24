import { cx } from '../cx';

export interface AvatarProps {
  /** Used for the image alt text and for the initials fallback. */
  name: string;
  src?: string;
  size?: 'sm' | 'md' | 'lg';
  className?: string;
}

/** Always a full circle, in every theme. */
const sizes = {
  sm: 'size-12 text-sm',
  md: 'size-16 text-lg',
  lg: 'size-28 text-3xl md:size-36 md:text-4xl',
} as const;

const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() ?? '')
    .join('');

export function Avatar({ name, src, size = 'md', className }: AvatarProps) {
  return src ? (
    <img src={src} alt={name} className={cx('shrink-0 rounded-round object-cover ring-1 ring-border', sizes[size], className)} />
  ) : (
    <span
      role="img"
      aria-label={name}
      className={cx(
        'inline-flex shrink-0 items-center justify-center rounded-round bg-surface-raised font-display ch-head text-fg ring-1 ring-border',
        sizes[size],
        className,
      )}
    >
      {initials(name)}
    </span>
  );
}
