import { cx } from '../cx';
import { Icon } from './Icon';

/** One to five stars. With `onChange` they are a choice (arrow keys work); without, a figure read as `text`. */
export function Stars({ value, label, text, onChange }: { value: number; label: string; text: (n: number) => string; onChange?: (n: number) => void }) {
  if (!onChange) {
    return (
      <span role="img" aria-label={text(value)} className="inline-flex gap-1 text-accent">
        {[1, 2, 3, 4, 5].map((n) => (
          <Icon key={n} name={n <= value ? 'starFull' : 'star'} size="sm" className={n <= value ? undefined : 'text-fg-subtle'} />
        ))}
      </span>
    );
  }
  return (
    <div role="radiogroup" aria-label={label} className="flex justify-center gap-1">
      {[1, 2, 3, 4, 5].map((n) => (
        <button
          key={n}
          type="button"
          role="radio"
          aria-checked={value === n}
          aria-label={text(n)}
          tabIndex={value === n || (value === 0 && n === 1) ? 0 : -1}
          onClick={() => onChange(n)}
          onKeyDown={(e) => {
            const step = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 }[e.key];
            if (!step) return;
            e.preventDefault();
            const next = Math.min(5, Math.max(1, (value || (step > 0 ? 0 : 2)) + step));
            onChange(next);
            (e.currentTarget.parentElement?.children[next - 1] as HTMLElement | undefined)?.focus();
          }}
          className={cx('tap flex size-12 items-center justify-center rounded-round outline-focus transition-colors transition-base active:scale-90 focus-visible:outline-2', n <= value ? 'text-accent' : 'text-fg-subtle')}
        >
          <Icon name={n <= value ? 'starFull' : 'star'} size="lg" />
        </button>
      ))}
    </div>
  );
}
