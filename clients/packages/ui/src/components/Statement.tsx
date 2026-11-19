import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface StatementProps {
  /** Small caps over the line, for example "Replies". */
  label: string;
  /** One line in words, for example "Usually replies within the hour". */
  value: ReactNode;
  /** An optional mark before the line, for example a seal. */
  mark?: ReactNode;
  className?: string;
}

/** A figure said in words: a quiet label over one elegant line (the luxury take on a stat tile). */
export function Statement({ label, value, mark, className }: StatementProps) {
  return (
    <div className={cx('flex flex-col gap-2 border-t border-border pt-4', className)}>
      <span className="ch-caps text-2xs text-fg-muted">{label}</span>
      <span className="flex items-center gap-2 font-display text-xl leading-snug tracking-tight text-fg">
        {mark}
        {value}
      </span>
    </div>
  );
}
