import type { ReactNode } from 'react';
import { cx } from '../cx';
import { initials } from './Avatar';
import { Icon } from './Icon';
import { Pill } from './Pill';

export interface PortraitCardProps {
  name: string;
  /** Without one the initials stand in its place. */
  src?: string | null;
  /** How the member stands, on glass at the top left, as every tag on a photo; City Elite in the accent with the logo's crown. */
  status?: string;
  /** A brand's stars in place of a status: the number and a check, as "5/5" reads like a photo's (user decision 2026-12-30). */
  rating?: string | null;
  elite?: boolean;
  /** One line under the name: place and audience. */
  detail: ReactNode;
  /** `feature`: the wider one of the City Elites' own row. */
  size?: 'grid' | 'feature';
  /** A round button on the photo's top right corner. */
  corner?: ReactNode;
  onClick: () => void;
}

/** Somebody as a square photo with their name on it (the Club, a profile's collaborators, saved brands; user decisions 2026-12-26 and 30). */
export function PortraitCard({ name, src, status, rating, elite, detail, size = 'grid', corner, onClick }: PortraitCardProps) {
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
        {status ? (
          <Pill tone={elite ? 'elite' : 'status'} className={cx('absolute gap-1.5', feature ? 'left-4 top-4 md:left-5 md:top-5' : 'left-3 top-3 md:left-4 md:top-4')}>
            {elite ? <Icon name="logo" size="xs" className="text-brand" /> : null}
            {rating ? <><span className="sr-only">{status}</span><span aria-hidden="true">{rating}</span><Icon name="check" size="xs" /></> : status}
          </Pill>
        ) : null}
        <span className={cx('relative flex w-full min-w-0 flex-col items-start', feature ? 'p-4 md:p-5' : 'p-3 md:p-4')}>
          <span className={cx('line-clamp-2 max-w-full font-display leading-tight text-on-photo', feature ? 'text-2xl' : 'text-lg md:text-xl')}>{name}</span>
          <span className="mt-0.5 block max-w-full truncate text-sm text-on-photo/80">{detail}</span>
        </span>
      </button>
      {corner ? <span className="absolute right-1.5 top-1.5 flex md:right-2.5 md:top-2.5">{corner}</span> : null}
    </div>
  );
}
