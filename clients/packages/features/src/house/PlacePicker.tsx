import { t } from '@collabhub/i18n';

export interface Places {
  all: boolean;
  ids: number[];
}

/**
 * What a tap makes of the choice (user decision 2026-12-25): picking every
 * place one by one is "All locations", and with "All locations" on each place
 * is on too, so that a tap takes one out. One always stays.
 */
export function togglePlace(own: number[], now: Places, id: number | 'all'): Places {
  if (id === 'all') return { all: true, ids: own };
  const on = now.all ? own : now.ids;
  const next = on.includes(id) ? on.filter((x) => x !== id) : [...on, id];
  if (next.length === 0) return now;
  return { all: own.every((x) => next.includes(x)), ids: next };
}

/** Where an invitation takes place: every location of the brand, or some of them. */
export function PlacePicker({ locations, value, onChange }: { locations: { id: number; label: string }[]; value: Places; onChange: (next: Places) => void }) {
  const own = locations.map((l) => l.id);
  const pill = (key: number | 'all', label: string, on: boolean) => (
    <button
      key={key}
      type="button"
      aria-pressed={on}
      onClick={() => onChange(togglePlace(own, value, key))}
      className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-left text-xs text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
    >
      {label}
    </button>
  );
  return (
    <div className="flex flex-wrap gap-2">
      {pill('all', t('builder.allLocations'), value.all)}
      {locations.map((l) => pill(l.id, l.label, value.all || value.ids.includes(l.id)))}
    </div>
  );
}
