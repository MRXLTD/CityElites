import { cx } from '../cx';

export interface AvatarProps {
  /** Used for the image alt text and for the initials fallback. */
  name: string;
  src?: string;
  size?: 'sm' | 'md' | 'lg';
  className?: string;
}

const sizes = { sm: 'size-9 text-xs', md: 'size-12 text-sm', lg: 'size-20 text-xl' } as const;

const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() ?? '')
    .join('');

export function Avatar({ name, src, size = 'md', className }: AvatarProps) {
  return src ? (
    <img src={src} alt={name} className={cx('shrink-0 rounded-pill object-cover', sizes[size], className)} />
  ) : (
    <span
      role="img"
      aria-label={name}
      className={cx(
        'inline-flex shrink-0 items-center justify-center rounded-pill bg-surface-raised font-display font-bold text-fg',
        sizes[size],
        className,
      )}
    >
      {initials(name)}
    </span>
  );
}
