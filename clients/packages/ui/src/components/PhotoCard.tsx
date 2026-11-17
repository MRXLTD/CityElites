import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface PhotoCardProps {
  /** Cover photo. When missing, a neutral surface is used. */
  src?: string | null;
  /** Describes the photo; leave empty when the title already says it. */
  alt?: string;
  eyebrow?: string;
  title: string;
  meta?: ReactNode;
  /** Top-left label, for example "You qualify". */
  tag?: string;
  /** Bottom row, for example spots left and the value. */
  footer?: ReactNode;
  onClick?: () => void;
  className?: string;
}

/** The invitation card: a photograph with the words on a scrim. */
export function PhotoCard({ src, alt = '', eyebrow, title, meta, tag, footer, onClick, className }: PhotoCardProps) {
  const body = (
    <>
      {src ? <img src={src} alt={alt} loading="lazy" className="absolute inset-0 size-full object-cover" /> : null}
      <div className="scrim-bottom absolute inset-0" aria-hidden="true" />
      {tag ? (
        <span className="absolute left-4 top-4 rounded-pill bg-fg px-3 py-1 text-xs font-bold text-bg">{tag}</span>
      ) : null}
      <div className="relative flex flex-1 flex-col justify-end gap-2 p-5 text-left text-on-photo">
        {eyebrow ? <span className="text-xs font-semibold uppercase tracking-widest opacity-90">{eyebrow}</span> : null}
        <span className="font-display text-2xl font-extrabold leading-tight tracking-tight">{title}</span>
        {meta ? <span className="flex flex-wrap gap-x-4 gap-y-1 text-sm font-medium">{meta}</span> : null}
        {footer ? <span className="mt-1 flex items-center justify-between gap-3 text-sm">{footer}</span> : null}
      </div>
    </>
  );
  const cls = cx(
    'relative flex min-h-72 w-full overflow-hidden rounded-xl bg-surface-raised shadow-md',
    onClick && 'outline-focus focus-visible:outline-2 focus-visible:outline-offset-2',
    className,
  );
  return onClick ? (
    <button type="button" onClick={onClick} className={cls}>
      {body}
    </button>
  ) : (
    <div className={cls}>{body}</div>
  );
}
