import type { ReactNode } from 'react';
import { cx } from '../cx';
import { initials } from './Avatar';
import { Icon } from './Icon';
import { Pill } from './Pill';

export interface PortraitCardProps {
  name: string;
  /** Without one the initials stand in its place. */
  src?: string | null;
  /** How the member stands, on glass above the name; City Elite in the accent with the logo's crown. */
  status?: string;
  elite?: boolean;
  /** One line under the name: place and audience. */
  detail: ReactNode;
  /** `feature`: the wider one of the City Elites' own row. */
  size?: 'grid' | 'feature';
  /** A round button on the photo's top right corner. */
  corner?: ReactNode;
  onClick: () => void;
}

/** Somebody as a large photo with their name on it (the Club, user decision 2026-12-26). */
export function PortraitCard({ name, src, status, elite, detail, size = 'grid', corner, onClick }: PortraitCardProps) {
  const feature = size === 'feature';
  return (
    <div className="relative size-full">
      <button
        type="button"
        onClick={onClick}
        className={cx(
          'group tap relative flex size-full items-end overflow-hidden rounded-lg bg-surface-raised text-left ring-1 ring-border outline-focus transition-transform transition-base active:scale-98 focus-visible:outline-2',
          feature ? 'ch-portrait-feature' : 'ch-portrait',
        )}
      >
        {src ? (
          <img src={src} alt="" loading="lazy" className="absolute inset-0 size-full object-cover" />
        ) : (
          <span aria-hidden="true" className={cx('ch-head absolute inset-x-0 top-1/4 text-center font-display text-fg-subtle', feature ? 'text-7xl' : 'text-5xl')}>
            {initials(name)}
          </span>
        )}
        <span aria-hidden="true" className="scrim-bottom absolute inset-0" />
        <span className={cx('relative flex w-full min-w-0 flex-col items-start', feature ? 'p-4 md:p-5' : 'p-3 md:p-4')}>
          {status ? (
            <Pill tone={elite ? 'elite' : 'status'} className="mb-2 gap-1.5">
              {elite ? <Icon name="logo" size="xs" /> : null}
              {status}
            </Pill>
          ) : null}
          <span className={cx('block max-w-full truncate font-display leading-tight text-on-photo', feature ? 'text-2xl' : 'text-lg md:text-xl')}>{name}</span>
          <span className="mt-0.5 block max-w-full truncate text-sm text-on-photo/80">{detail}</span>
        </span>
      </button>
      {corner ? <span className="absolute right-1.5 top-1.5 flex md:right-2.5 md:top-2.5">{corner}</span> : null}
    </div>
  );
}
