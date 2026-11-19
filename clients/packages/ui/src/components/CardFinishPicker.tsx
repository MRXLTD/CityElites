import { cardFinishes } from '@collabhub/tokens';
import { cx } from '../cx';
import { Icon } from './Icon';

/** The member card finishes as small cards to pick from (App Settings). */
export function CardFinishPicker({ label, value, onChange }: { label: string; value: string; onChange: (name: string) => void }) {
  return (
    <div role="radiogroup" aria-label={label} className="grid grid-cols-3 gap-3 sm:grid-cols-4 md:grid-cols-7">
      {cardFinishes.map((f) => {
        const on = f.name === value;
        return (
          <button
            key={f.name}
            type="button"
            role="radio"
            aria-checked={on}
            onClick={() => onChange(f.name)}
            className="tap group flex flex-col items-center gap-2 rounded-md outline-focus focus-visible:outline-2 focus-visible:outline-offset-2"
          >
            <span
              style={{ backgroundImage: f.background, color: f.ink }}
              className={cx(
                'flex aspect-card w-full items-center justify-center rounded-md shadow-sm ring-1 ring-border transition-transform transition-base group-active:scale-95',
                on && 'ring-2 ring-fg ring-offset-2 ring-offset-surface',
              )}
            >
              {on ? <Icon name="check" size="sm" /> : null}
            </span>
            <span className={cx('text-xs', on ? 'text-fg' : 'text-fg-muted')}>{f.label}</span>
          </button>
        );
      })}
    </div>
  );
}
