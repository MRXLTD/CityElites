import { useRef, type PointerEvent } from 'react';
import { cx } from '../cx';
import { TierBadge, type Tier } from './TierBadge';

export interface MemberCardProps {
  name: string;
  memberNumber: string;
  tier: Tier;
  tierLabel: string;
  scoreLabel: string;
  /** 0 to 100. */
  score: number;
  detail: string;
  memberLabel: string;
  className?: string;
}

/** The pearl member card. The shimmer follows the pointer and rests for reduced-motion users. */
export function MemberCard({
  name,
  memberNumber,
  tier,
  tierLabel,
  scoreLabel,
  score,
  detail,
  memberLabel,
  className,
}: MemberCardProps) {
  const ref = useRef<HTMLDivElement>(null);
  const move = (e: PointerEvent<HTMLDivElement>) => {
    const el = ref.current;
    if (!el) return;
    const b = el.getBoundingClientRect();
    el.style.setProperty('--ch-shimmer-x', `${((e.clientX - b.left) / b.width) * 100}%`);
    el.style.setProperty('--ch-shimmer-y', `${((e.clientY - b.top) / b.height) * 100}%`);
  };
  const leave = () => {
    ref.current?.style.removeProperty('--ch-shimmer-x');
    ref.current?.style.removeProperty('--ch-shimmer-y');
  };
  return (
    <div
      ref={ref}
      onPointerMove={move}
      onPointerLeave={leave}
      style={{ aspectRatio: 1.62 }}
      className={cx(
        'ch-shimmer relative flex flex-col justify-between overflow-hidden rounded-xl bg-member-card p-5 text-on-member-card shadow-lg',
        className,
      )}
    >
      <div className="relative flex items-start justify-between">
        <div>
          <p className="text-xs font-semibold uppercase tracking-widest opacity-70">{memberLabel}</p>
          <p className="text-sm font-bold">
            {memberNumber} · {name}
          </p>
        </div>
        <TierBadge tier={tier} label={tierLabel} surface="card" />
      </div>
      <div className="relative flex items-end justify-between">
        <p className="font-display text-7xl font-extrabold leading-none tracking-tighter">
          {score}
          <span className="align-top text-2xl">%</span>
        </p>
        <div className="text-right">
          <p className="text-xs font-semibold uppercase tracking-widest opacity-70">{scoreLabel}</p>
          <p className="text-sm font-bold">{detail}</p>
        </div>
      </div>
    </div>
  );
}
