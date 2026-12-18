import { cardFinishBackground, cardFinishes, cardStatuses, statusAllows, type CardStatus } from '@collabhub/tokens';
import { cx } from '../cx';
import { Icon } from './Icon';

export interface CardFinishGroup {
  /** The status's name, e.g. "Insider". */
  title: string;
  /** Beside the title: "Your status" or "Reach Insider"; empty for a status already passed. */
  note: string;
}

/**
 * The member card finishes to pick from (Card Settings), grouped by the status
 * that unlocks them. Finishes above the member's status are shown dimmed and
 * cannot be picked (no lock icons: user decision 2026-12-18).
 */
export function CardFinishPicker({
  label,
  value,
  status,
  groups,
  onChange,
}: {
  label: string;
  value: string;
  /** The member's status. */
  status: string;
  groups: Record<CardStatus, CardFinishGroup>;
  onChange: (name: string) => void;
}) {
  return (
    <div role="radiogroup" aria-label={label} className="flex flex-col divide-y divide-border">
      {cardStatuses.map((s) => {
        const open = statusAllows(status, s);
        const mine = s === status;
        return (
          <section key={s} className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0">
            <div className="flex items-baseline justify-between gap-3">
              <h3 className={cx('font-display text-lg', s === 'city_elite' && 'text-action')}>{groups[s].title}</h3>
              <span className={cx('text-xs', mine ? 'text-action' : 'text-fg-muted')}>{groups[s].note}</span>
            </div>
            <div className="grid grid-cols-3 gap-3 sm:grid-cols-4">
              {cardFinishes
                .filter((f) => f.status === s)
                .map((f) => {
                  const on = f.name === value;
                  return (
                    <button
                      key={f.name}
                      type="button"
                      role="radio"
                      aria-checked={on}
                      aria-disabled={!open}
                      disabled={!open}
                      aria-label={open ? f.label : `${f.label}, ${groups[s].note}`}
                      onClick={() => open && onChange(f.name)}
                      className="tap group flex flex-col items-center gap-2 rounded-md outline-focus focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed"
                    >
                      <span
                        style={{ backgroundImage: cardFinishBackground(f), color: f.ink }}
                        className={cx(
                          'flex aspect-card w-full items-center justify-center rounded-md shadow-sm ring-1 ring-border transition-transform transition-base',
                          open ? 'group-active:scale-95' : 'opacity-35',
                          on && 'ring-2 ring-fg ring-offset-2 ring-offset-surface',
                        )}
                      >
                        {on ? <Icon name="check" size="sm" /> : null}
                      </span>
                      <span className={cx('text-xs', on ? 'text-fg' : open ? 'text-fg-muted' : 'text-fg-subtle')}>{f.label}</span>
                    </button>
                  );
                })}
            </div>
          </section>
        );
      })}
    </div>
  );
}
