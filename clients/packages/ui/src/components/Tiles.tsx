import { cardFinishBackground, cardFinishes } from '@collabhub/tokens';
import type { CSSProperties, ReactNode } from 'react';
import { cx } from '../cx';
import { initials } from './Avatar';
import { Icon, type IconProps } from './Icon';

const press = 'tap outline-focus transition-transform transition-base active:scale-98 focus-visible:outline-2';

/**
 * A mosaic of tiles (Home and the Desk, user decision 2026-12-26): two columns
 * on phones, four from tablets up. Tiles say how much of it they take.
 */
export function Tiles({ children }: { children: ReactNode }) {
  return <div className="ch-tiles">{children}</div>;
}

export interface PhotoTileProps {
  src?: string | null;
  /** Without a photo: a person's initials. */
  person?: string;
  /** On glass in the corner: why it is here. */
  tag: string;
  title: string;
  detail?: ReactNode;
  /** `hero`: the large one that comes first. */
  size?: 'hero' | 'photo';
  /** Two columns, where the row would have a hole otherwise (a number only from tablets up). */
  wide?: boolean;
  /** A button of its own on the tile. */
  action?: ReactNode;
  onClick: () => void;
}

/** A photo with what it is about on it; the whole tile opens it. */
export function PhotoTile({ src, person, tag, title, detail, size = 'photo', wide, action, onClick }: PhotoTileProps) {
  const hero = size === 'hero';
  return (
    <div className={cx('relative', hero ? 'ch-tile-hero' : 'ch-tile-photo', wide && 'ch-tile-wide')}>
      <button type="button" onClick={onClick} className={cx(press, 'relative flex size-full items-end overflow-hidden rounded-lg bg-surface-raised text-left ring-1 ring-border')}>
        {src ? (
          <img src={src} alt="" className="absolute inset-0 size-full object-cover" />
        ) : person ? (
          <span aria-hidden="true" className="ch-head absolute inset-x-0 top-1/4 text-center font-display text-6xl text-fg-subtle">{initials(person)}</span>
        ) : null}
        <span aria-hidden="true" className="ch-tile-shade absolute inset-0" />
        <span className="ch-caps glass absolute left-3 top-3 rounded-pill px-2.5 py-1 text-2xs text-fg ring-1 ring-border md:left-4 md:top-4">{tag}</span>
        <span className={cx('relative flex w-full min-w-0 flex-col text-on-photo', hero ? 'p-4 md:p-5' : 'p-3 md:p-4', action && 'pb-18 md:pb-20')}>
          <span className={cx('line-clamp-2 font-display leading-tight', hero ? 'text-2xl md:text-3xl' : 'text-base md:text-lg')}>{title}</span>
          {detail ? <span className="mt-1 truncate text-sm opacity-80">{detail}</span> : null}
        </span>
      </button>
      {action ? <span className="absolute bottom-4 left-4 flex md:bottom-5 md:left-5">{action}</span> : null}
    </div>
  );
}

/** A number and what it counts; it opens that list. */
export function NumberTile({ value, label, art, wide, onClick }: { wide?: boolean; value: string | number; label: string; /** Stands out: on this instead of the plain surface. */ art?: { className: string; style?: CSSProperties }; onClick?: () => void }) {
  const cls = cx('flex size-full flex-col justify-between gap-3 rounded-lg p-4 text-left', art ? art.className : 'bg-surface text-fg ring-1 ring-border', wide && 'md:col-span-2');
  const body = (
    <>
      <span className="font-display ch-head text-4xl leading-none tracking-tight">{value}</span>
      <span className={cx('text-sm', !art && 'text-fg-muted')}>{label}</span>
    </>
  );
  return onClick ? (
    <button type="button" onClick={onClick} style={art?.style} className={cx(press, cls)}>
      {body}
    </button>
  ) : (
    <div style={art?.style} className={cls}>
      {body}
    </div>
  );
}

/** One thing to do, twice as high as a number: an icon above its word. */
export function ActionTile({ icon, label, art, onClick }: { icon: IconProps['name']; label: string; art: { className: string; style?: CSSProperties }; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} style={art.style} className={cx(press, 'ch-tile-tall flex flex-col justify-between rounded-lg p-4 text-left md:p-5', art.className)}>
      <Icon name={icon} size="lg" />
      <span className="font-display text-2xl leading-tight md:text-3xl">{label}</span>
    </button>
  );
}

/** The member's own card, in its finish. */
export function CardTile({ finish, status, elite, title, number, onClick }: { finish?: string | null; status?: string; elite?: boolean; title: string; number?: string; onClick: () => void }) {
  const f = cardFinishes.find((x) => x.name === finish);
  return (
    <button
      type="button"
      onClick={onClick}
      style={f ? ({ '--ch-gradient-member-card': cardFinishBackground(f), '--ch-color-on-member-card': f.ink } as CSSProperties) : undefined}
      className={cx(press, 'ch-tile-tall flex flex-col justify-between rounded-lg bg-member-card p-4 text-left text-on-member-card ring-1 ring-border md:p-5')}
    >
      <span aria-hidden="true" className="ch-caps flex items-center gap-1.5 text-2xs font-semibold">
        {elite ? <Icon name="logo" size="xs" /> : null}
        {status}
      </span>
      <span>
        <span className="block font-display text-2xl leading-tight">{title}</span>
        {number ? <span aria-hidden="true" className="mt-1 block text-sm tracking-wide">{number}</span> : null}
      </span>
    </button>
  );
}

/** Two columns wide, for something of its own. */
export function WideTile({ children, ...rest }: { children: ReactNode; 'aria-labelledby'?: string }) {
  return (
    <section {...rest} className="ch-tile-wide flex min-w-0 flex-col justify-between gap-3 rounded-lg bg-surface p-4 ring-1 ring-border md:p-5">
      {children}
    </section>
  );
}
