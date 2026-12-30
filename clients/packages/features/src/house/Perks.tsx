import { Chips } from './Chips';
import { useHouseOptions } from './queries';

/** "Insider and up", "Club and up", "City Elite", or everyone (null). */
export function StatusChips({ value, onChange, everyone }: { value: string | null; onChange: (status: string | null) => void; everyone: string }) {
  const statuses = useHouseOptions().data?.statuses ?? [];
  return <Chips items={[{ value: '', label: everyone }, ...statuses.map((s) => ({ value: s.status, label: s.label }))]} selected={[value ?? '']} onToggle={(v) => onChange(v || null)} />;
}
