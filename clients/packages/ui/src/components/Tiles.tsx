import { useRef, useState, type CSSProperties, type ReactNode } from 'react';
import { cardFinishBackground, cardFinishes } from '@collabhub/tokens';
import { cx } from '../cx';
import { initials } from './Avatar';
import { useCardLight } from './cardLight';
import { CardShimmer } from './CardShimmer';
import { Icon, type IconProps } from './Icon';
import { glassTones, type StatusTone } from './Pill';

const press = 'tap outline-focus transition-transform transition-base active:scale-98 focus-visible:outline-2';

/**
 * A mosaic of tiles (Home on both sides, user decision 2026-12-26): two columns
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
  tagState?: StatusTone;
  title: string;
  detail?: ReactNode;
  /** `hero`: the large one that comes first; `slide`: the same as one of several in a TileRow. */
  size?: 'hero' | 'slide' | 'photo';
  /** Two columns, where the row would have a hole otherwise (a number only from tablets up). */
  wide?: boolean;
  onClick: () => void;
}

/** A photo with what it is about on it; the whole tile opens it. */
export function PhotoTile({ src, person, tag, tagState, title, detail, size = 'photo', wide, onClick }: PhotoTileProps) {
  const hero = size !== 'photo';
  return (
    <div className={cx('relative', size === 'slide' ? 'ch-tile-slide' : hero ? 'ch-tile-hero' : 'ch-tile-photo', wide && 'ch-tile-wide')}>
      <button type="button" onClick={onClick} className={cx(press, 'relative flex size-full items-end overflow-hidden rounded-lg bg-surface-raised text-left ring-1 ring-border')}>
        {src ? (
          <img src={src} alt="" className="absolute inset-0 size-full object-cover" />
        ) : person ? (
          <span aria-hidden="true" className="ch-head absolute inset-x-0 top-1/4 text-center font-display text-6xl text-fg-subtle">{initials(person)}</span>
        ) : null}
        <span aria-hidden="true" className="ch-tile-shade absolute inset-0" />
        <span className={cx('ch-photo-tag ch-caps absolute left-3 top-3 rounded-pill px-2.5 py-1 text-2xs md:left-4 md:top-4', tagState ? glassTones[tagState] : 'glass text-fg ring-1 ring-border')}>{tag}</span>
        <span className={cx('relative flex w-full min-w-0 flex-col text-on-photo', hero ? 'p-4 md:p-5' : 'p-3 md:p-4')}>
          <span className={cx('line-clamp-2 font-display leading-tight', hero ? 'text-2xl md:text-3xl' : 'text-base md:text-lg')}>{title}</span>
          {detail ? <span className="mt-1 truncate text-sm opacity-80">{detail}</span> : null}
        </span>
      </button>
    </div>
  );
}

/** Scrolled this far, an edge fades in full. */
const FADES = 80;

/**
 * Several large tiles in the place of one (who comes next, user decision
 * 2026-12-30): one after another to swipe, the next one looks in from the edge.
 * The dots say how many and lead to each.
 */
export function TileRow({ label, dotLabel, children }: { label: string; dotLabel: (n: number) => string; children: ReactNode[] }) {
  const row = useRef<HTMLDivElement>(null);
  const [index, setIndex] = useState(0);
  const step = (el: HTMLElement) => (el.children[1] as HTMLElement | undefined ? (el.children[1] as HTMLElement).offsetLeft - (el.children[0] as HTMLElement).offsetLeft : el.clientWidth);
  return (
    <div role="group" aria-label={label} className="ch-tile-hero flex min-w-0 flex-col">
      <div
        ref={row}
        onScroll={(e) => {
          const el = e.currentTarget;
          const left = el.scrollWidth - el.clientWidth - el.scrollLeft;
          el.style.setProperty('--ch-before', Math.min(1, Math.max(0, el.scrollLeft) / FADES).toFixed(2));
          el.style.setProperty('--ch-after', Math.min(1, Math.max(0, left) / FADES).toFixed(2));
          setIndex(el.scrollLeft + el.clientWidth >= el.scrollWidth - 4 ? children.length - 1 : Math.round(el.scrollLeft / step(el)));
        }}
        className="ch-tile-row tap no-scrollbar"
      >
        {children}
      </div>
      <span className="flex h-6 items-end justify-center">
        {children.map((_, i) => (
          <button
            key={i}
            type="button"
            aria-label={dotLabel(i + 1)}
            aria-current={i === index ? 'true' : undefined}
            onClick={() => row.current?.scrollTo({ left: i * step(row.current), behavior: 'smooth' })}
            className="tap flex h-5 min-w-5 items-center justify-center outline-focus focus-visible:outline-2"
          >
            <span aria-hidden="true" className={cx('block h-1.5 rounded-round transition-all transition-base', i === index ? 'w-5 bg-fg' : 'w-1.5 bg-fg/40')} />
          </button>
        ))}
      </span>
    </div>
  );
}

/** A number and what it counts; it opens that list. `icon`: large and dim behind it, cut off by the tile's edge (user decision 2026-12-30). */
export function NumberTile({ value, label, icon, art, wide, onClick }: { icon?: IconProps['name']; wide?: boolean; value: string | number; label: string; /** Stands out: on this instead of the plain surface. */ art?: { className: string; style?: CSSProperties }; onClick?: () => void }) {
  const cls = cx('relative isolate flex size-full flex-col justify-between gap-3 overflow-hidden rounded-lg p-4 text-left', art ? art.className : 'bg-surface text-fg ring-1 ring-border', wide && 'md:col-span-2');
  const body = (
    <>
      {icon ? <Icon name={icon} size="tile" className="ch-tile-icon" /> : null}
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

/** The member's own card, in its finish and with its own light (user decision 2026-12-30). */
export function CardTile({ finish, shimmer = 'matte', seed, status, elite, title, number, onClick }: { finish?: string | null; shimmer?: string; /** Scatters the glitter as on the card: the member's handle. */ seed: string; status?: string; elite?: boolean; title: string; number?: string; onClick: () => void }) {
  const f = cardFinishes.find((x) => x.name === finish);
  const tile = useRef<HTMLButtonElement>(null);
  const light = useCardLight(tile, shimmer !== 'matte');
  return (
    <button
      ref={tile}
      type="button"
      onClick={onClick}
      style={f ? ({ '--ch-gradient-member-card': cardFinishBackground(f), '--ch-color-on-member-card': f.ink } as CSSProperties) : undefined}
      className={cx(press, 'ch-tile-tall relative isolate flex flex-col justify-between overflow-hidden rounded-lg bg-member-card p-4 text-left text-on-member-card ring-1 ring-border md:p-5')}
    >
      <CardShimmer shimmer={shimmer} finish={f ?? cardFinishes[0]!} light={light} seed={seed} />
      <span aria-hidden="true" className="ch-caps relative flex items-center gap-1.5 text-2xs font-semibold">
        {elite ? <Icon name="logo" size="xs" /> : null}
        {status}
      </span>
      <span className="relative">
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

/** The way to the Club: its name beside a few of its members' faces, scattered in different sizes. On phones the words stand together at its top, on desktops at its top and foot, as on the other tiles (user decisions 2026-12-30). */
export function ClubTile({ title, detail, faces, onClick }: { title: string; detail: string; faces: readonly string[]; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} className={cx(press, 'ch-tile-wide ch-club-tile relative flex flex-col justify-start lg:justify-between overflow-hidden rounded-lg bg-surface p-4 text-left ring-1 ring-border md:p-5')}>
      <span className="flex items-center gap-2.5 font-display text-2xl leading-tight text-fg">
        <Icon name="logo" size="lg" />
        {title}
      </span>
      <span className="ch-club-detail mt-1 text-sm text-fg-muted">{detail}</span>
      <span aria-hidden="true" className="ch-faces">
        {faces.slice(0, 6).map((src) => (
          <img key={src} src={src} alt="" loading="lazy" />
        ))}
      </span>
    </button>
  );
}
