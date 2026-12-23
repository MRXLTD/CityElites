import { useCallback, useRef, type CSSProperties, type PointerEvent, type ReactNode } from 'react';
import { cardFinishBackground, cardFinishes } from '@collabhub/tokens';
import { cx } from '../cx';
import { Glitter, type GlitterHandle } from './Glitter';
import { useTiltLight } from './tiltLight';

export interface MemberPassProps {
  /** The house name, set in the card's own ink (the accent would vanish on it). */
  brand: string;
  name: string;
  handle: string;
  /** An optional photo. The card carries none: the brand checks the face against the scanned card. */
  photo?: ReactNode;
  /** Top-right mark, for example a TierBadge on the card surface. */
  badge?: ReactNode;
  /** Label/value pairs: member number, member since. */
  facts: { label: string; value: string }[];
  /** The scannable code (for example a QrCode). */
  code: ReactNode;
  /** Accessible name of the whole card. */
  label: string;
  /** A finish name from the tokens' cardFinishes; the theme's member card when missing or unknown. */
  finish?: string;
  /** sheen (default), holo, glitter or matte. */
  shimmer?: string;
  /** A small preview (settings): smaller type and padding, always landscape. */
  compact?: boolean;
  /** Tighter spacing for short screens (a phone turned sideways). */
  dense?: boolean;
  className?: string;
}

/**
 * The member's card, shown full screen at the door: the pearl gradient with a
 * moving sheen, upright when the screen is upright and landscape when turned. On a phone the
 * shimmer follows the device's tilt like light on a real card; on a static
 * device it animates by itself, and the card leans towards the pointer (not
 * for reduced-motion users).
 */
export function MemberPass({ brand, name, handle, photo, badge, facts, code, label, finish, shimmer = 'matte', compact, dense, className }: MemberPassProps) {
  // The finish replaces the card tokens on this card only (and its badge follows).
  const f = cardFinishes.find((x) => x.name === finish);
  const style = f ? ({ '--ch-gradient-member-card': cardFinishBackground(f), '--ch-color-on-member-card': f.ink, '--ch-color-member-card-edge': f.edge } as CSSProperties) : undefined;
  const ref = useRef<HTMLDivElement>(null);
  // On phones the shimmer follows the device's tilt; elsewhere it animates on its own.
  const glitter = useRef<GlitterHandle>(null);
  const catchLight = useCallback((x: number, y: number) => glitter.current?.catchLight(x, y), []);
  useTiltLight(ref, shimmer !== 'matte', catchLight);
  const still = () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  const tilt = (e: PointerEvent<HTMLDivElement>) => {
    const el = ref.current;
    if (!el || still() || e.pointerType === 'touch') return;
    const b = el.getBoundingClientRect();
    const x = (e.clientX - b.left) / b.width - 0.5;
    const y = (e.clientY - b.top) / b.height - 0.5;
    el.style.transform = `perspective(1200px) rotateY(${x * 8}deg) rotateX(${-y * 8}deg)`;
    glitter.current?.catchLight(x * 2, y * 2);
  };
  const rest = () => {
    if (ref.current) ref.current.style.transform = '';
  };

  return (
    <section
      ref={ref}
      aria-label={label}
      data-shimmer={shimmer}
      style={style}
      onPointerMove={tilt}
      onPointerLeave={rest}
      className={cx(
        'ch-shimmer relative isolate flex w-full flex-col overflow-hidden rounded-member bg-member-card text-left text-on-member-card shadow-lg ring-1 ring-border transition-transform transition-base',
        // Upright when the screen is upright, landscape when it is turned (or wide).
        compact ? 'aspect-card p-4' : dense ? 'aspect-card-upright p-5 landscape:aspect-card' : 'aspect-card-upright p-6 landscape:aspect-card landscape:p-8',
        className,
      )}
    >
      {shimmer === 'glitter' ? <Glitter ref={glitter} seed={handle} /> : null}
      <div className="relative flex items-start justify-between gap-4">
        <span className={cx('font-display font-bold uppercase leading-none tracking-tighter', compact ? 'text-sm' : 'text-xl')}>{brand}</span>
        {badge}
      </div>

      <div className={cx('relative mt-auto flex justify-between', compact ? 'flex-row items-end gap-3' : 'flex-col gap-6 landscape:flex-row landscape:items-end')}>
        <div className={cx('flex min-w-0 flex-col', compact || dense ? 'gap-2' : 'gap-5')}>
          {photo ?? null}
          <div className="min-w-0">
            <p className={cx('-mb-1 truncate pb-1 font-display ch-head leading-none tracking-tight', compact ? 'text-lg' : dense ? 'text-2xl' : 'text-3xl landscape:text-4xl')}>{name}</p>
            <p className={cx('font-semibold opacity-70', compact || dense ? 'mt-1 text-xs' : 'mt-2 text-sm')}>@{handle}</p>
          </div>
          {compact ? null : (
            <dl className="flex gap-8">
              {facts.map((f) => (
                <div key={f.label}>
                  <dt className="ch-caps text-2xs opacity-70">{f.label}</dt>
                  <dd className="mt-1 font-display text-base font-semibold tracking-wide">{f.value}</dd>
                </div>
              ))}
            </dl>
          )}
        </div>
        <div className={compact ? 'shrink-0' : 'self-center landscape:self-end'}>{code}</div>
      </div>
    </section>
  );
}
