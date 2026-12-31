import { UpgradeCard, useUpgrade } from '../plans/UpgradeCard';
import { Chips } from './Chips';
import { useHouseOptions } from './queries';

/** "Insider and up", "Club and up", "City Elite", or everyone (null). */
export function StatusChips({ value, onChange, everyone, only }: { value: string | null; onChange: (status: string | null) => void; everyone: string; /** No other status than this one. */ only?: string }) {
  const statuses = (useHouseOptions().data?.statuses ?? []).filter((s) => only === undefined || s.status === only);
  return <Chips items={[{ value: '', label: everyone }, ...statuses.map((s) => ({ value: s.status, label: s.label }))]} selected={[value ?? '']} onToggle={(v) => onChange(v || null)} />;
}

/** Who an invitation is for. Without it in the plan everyone, or what the invitation has already (user decision 2026-12-31). */
export function StatusChoice({ was, ...chips }: { was: string | null; value: string | null; onChange: (status: string | null) => void; everyone: string }) {
  const upgrade = useUpgrade('by_status');
  if (!upgrade) return <StatusChips {...chips} />;
  return (
    <>
      {was ? <StatusChips {...chips} only={was} /> : null}
      <UpgradeCard feature="by_status" shape="row" />
    </>
  );
}
