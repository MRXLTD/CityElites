import { Icon, Pill } from '@collabhub/ui';
import { standingLine } from './format';

type Badge = { tier: string; label: string } | null | undefined;

/** The standing seal shown beside a name: only for members who have earned one. */
export function StandingSeal({ badge }: { badge: Badge }) {
  if (!badge) return null;
  return (
    <Pill tone="accent">
      <Icon name="seal" size="sm" className="mr-1" />
      {standingLine(badge.tier, 10)}
    </Pill>
  );
}
