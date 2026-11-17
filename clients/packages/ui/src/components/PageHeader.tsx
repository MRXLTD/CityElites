import type { ReactNode } from 'react';
import { Icon } from './Icon';

export interface PageHeaderProps {
  title: string;
  subtitle?: string;
  /** Shows a back button when provided. */
  onBack?: () => void;
  backLabel?: string;
  actions?: ReactNode;
}

export function PageHeader({ title, subtitle, onBack, backLabel, actions }: PageHeaderProps) {
  return (
    <header className="flex items-start justify-between gap-4 px-5 pb-4 pt-6">
      <div className="flex min-w-0 items-start gap-3">
        {onBack ? (
          <button
            type="button"
            onClick={onBack}
            aria-label={backLabel}
            className="mt-1 flex size-10 shrink-0 items-center justify-center rounded-pill bg-surface text-fg ring-1 ring-border outline-focus focus-visible:outline-2"
          >
            <Icon name="back" size="sm" />
          </button>
        ) : null}
        <div className="min-w-0">
          <h1 className="font-display text-3xl font-extrabold leading-tight tracking-tight">{title}</h1>
          {subtitle ? <p className="mt-1 text-sm text-fg-muted">{subtitle}</p> : null}
        </div>
      </div>
      {actions}
    </header>
  );
}
