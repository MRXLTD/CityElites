import { cx } from '../cx';
import { Icon } from './Icon';
import { useTheme } from './ThemeProvider';

/** The accent swatches from App Settings. Calls back so the choice can be saved. */
export function AccentPicker({ label, nameOf, onPick }: { label: string; /** What a colour is called. */ nameOf?: (name: string) => string; onPick?: (name: string) => void }) {
  const { accents, accent, setAccent } = useTheme();
  return (
    <div role="radiogroup" aria-label={label} className="grid grid-cols-6 gap-3 sm:grid-cols-11">
      {accents.map((a) => {
        const on = a.name === accent.name;
        return (
          <button
            key={a.name}
            type="button"
            role="radio"
            aria-checked={on}
            aria-label={nameOf?.(a.name) ?? a.label}
            onClick={() => {
              setAccent(a.name);
              onPick?.(a.name);
            }}
            style={{ backgroundColor: a.swatch, color: a.dark.onFill }}
            className={cx(
              'tap flex aspect-square w-full max-w-12 items-center justify-center rounded-round outline-focus transition-transform transition-base active:scale-90 focus-visible:outline-2 focus-visible:outline-offset-2',
              on && 'ring-2 ring-fg ring-offset-2 ring-offset-surface',
            )}
          >
            {on ? <Icon name="check" size="sm" /> : null}
          </button>
        );
      })}
    </div>
  );
}
