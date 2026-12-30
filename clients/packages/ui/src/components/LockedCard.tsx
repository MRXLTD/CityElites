import { cx } from '../cx';
import { Icon } from './Icon';

/**
 * Something the brand's plan leaves out (user decision 2026-12-30): it stays
 * where it would be, dimmed and blurred, and says in its middle what opens it.
 * `card` is as large as an invitation's, `row` as high as a line of a list,
 * `page` fills the place of a whole list.
 */
export function LockedCard({ photo, title, body, shape = 'card', onClick }: { photo: string; title: string; body: string; shape?: 'card' | 'row' | 'page'; /** Left out: there is nothing they can do here themselves. */ onClick?: () => void }) {
  const Tag = onClick ? 'button' : 'div';
  return (
    <Tag
      type={onClick ? 'button' : undefined}
      onClick={onClick}
      className={cx('relative isolate flex w-full items-center justify-center overflow-hidden rounded-lg bg-surface text-center text-on-photo ring-1 ring-border', onClick && 'tap outline-focus transition-transform transition-base active:scale-98 focus-visible:outline-2', shape === 'card' ? 'ch-card-photo ch-card-wide' : shape === 'page' ? 'min-h-96' : 'min-h-24')}
    >
      <img src={photo} alt="" draggable={false} className="ch-locked-photo absolute inset-0 -z-20 size-full object-cover" />
      <span aria-hidden="true" className="absolute inset-0 -z-10 bg-scrim/60" />
      <span className="flex max-w-80 flex-col items-center gap-1.5 p-4">
        <span className="flex items-center gap-2 font-display text-xl leading-tight">
          <Icon name="lock" size="sm" />
          {title}
        </span>
        <span className="text-sm opacity-85">{body}</span>
      </span>
    </Tag>
  );
}
