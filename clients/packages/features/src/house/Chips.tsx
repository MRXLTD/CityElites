/** Pills to pick from. */
export function Chips<T extends string | number>({ items, selected, onToggle }: { items: { value: T; label: string }[]; selected: T[]; onToggle: (v: T) => void }) {
  return (
    <div className="flex flex-wrap gap-2">
      {items.map((it) => (
        <button
          key={String(it.value)}
          type="button"
          aria-pressed={selected.includes(it.value)}
          onClick={() => onToggle(it.value)}
          className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-xs text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base focus-visible:outline-2 disabled:opacity-40 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
        >
          {it.label}
        </button>
      ))}
    </div>
  );
}
