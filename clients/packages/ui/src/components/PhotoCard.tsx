import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface PhotoCardProps {
  /** Cover photo. When missing, a neutral surface is used. */
  src?: string | null;
  /** Describes the photo; leave empty when the title already says it. */
  alt?: string;
  /** A short line under the title, for example the brand. */
  eyebrow?: string;
  title: string;
  /** Accent line under the title, for example the value and date. */
  meta?: ReactNode;
  /** Top-left label on the photo, for example "You qualify". */
  tag?: string;
  /** Bottom row, for example spots left. */
  footer?: ReactNode;
  onClick?: () => void;
  className?: string;
}

/** The poster card: a tall photograph, the words underneath it. */
export function PhotoCard({ src, alt = '', eyebrow, title, meta, tag, footer, onClick, className }: PhotoCardProps) {
  const body = (
    <>
      <span className="relative block aspect-4/5 w-full overflow-hidden rounded-lg bg-surface-raised ring-1 ring-border transition-transform transition-base group-active:scale-98">
        {src ? (
          <img src={src} alt={alt} loading="lazy" className="absolute inset-0 size-full object-cover transition-transform transition-slow group-hover:scale-105" />
        ) : null}
        {tag ? <span className="ch-caps absolute left-3 top-3 rounded-pill bg-action-gradient px-2.5 py-1 text-2xs text-action-fg shadow-sm">{tag}</span> : null}
      </span>
      <span className="mt-3 block font-display text-base leading-snug tracking-tight text-fg transition-colors transition-base group-hover:text-accent md:text-lg">
        {title}
      </span>
      {meta ? <span className="mt-1.5 flex flex-wrap gap-x-3 gap-y-0.5 text-sm text-fg-muted">{meta}</span> : null}
      {eyebrow ? <span className="mt-0.5 block truncate text-sm text-fg-muted">{eyebrow}</span> : null}
      {footer ? <span className="mt-1 flex flex-wrap items-center justify-between gap-2 text-sm text-fg-muted">{footer}</span> : null}
    </>
  );
  const cls = cx('group tap flex w-full flex-col text-left', onClick && 'outline-focus focus-visible:outline-2 focus-visible:outline-offset-4', className);
  return onClick ? (
    <button type="button" onClick={onClick} className={cls}>
      {body}
    </button>
  ) : (
    <div className={cls}>{body}</div>
  );
}
