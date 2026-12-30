import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';
import type { IconName } from './icons';

export interface EmptyStateProps {
  icon: IconName;
  title: string;
  body: string;
  action?: ReactNode;
}

export function EmptyState({ icon, title, body, action }: EmptyStateProps) {
  return (
    <div className="flex flex-col items-center gap-3 px-6 py-10 text-center">
      {/* A heart is red in every theme (user decision 2026-12-30). */}
      <span className={cx('flex size-14 items-center justify-center rounded-round', icon === 'heart' ? 'bg-surface-raised text-badge' : 'bg-accent-soft text-accent')}>
        <Icon name={icon} size="lg" />
      </span>
      <h3 className="font-display text-2xl ch-head tracking-tight text-fg">{title}</h3>
      <p className="max-w-xs text-sm text-fg-muted">{body}</p>
      {action}
    </div>
  );
}
