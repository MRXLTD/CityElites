import { t } from '@collabhub/i18n';
import { Icon, cx } from '@collabhub/ui';
import { forwardRef } from 'react';
import { isPlatform, platformName } from '../format';

/**
 * One social platform as a row (user decision 2026-12-18; Account and the
 * creator application, web as in the app): the platform's icon, "@", the
 * handle and a round button. `added` greys nothing and turns the button into
 * a muted "−"; otherwise the row is greyed with an accent "+".
 */
export const HandleRow = forwardRef<
  HTMLInputElement,
  {
    platform: string;
    value: string;
    added: boolean;
    disabled?: boolean;
    onChange: (value: string) => void;
    onButton: () => void;
    onEnter?: () => void;
  }
>(function HandleRow({ platform: p, value, added, disabled, onChange, onButton, onEnter }, ref) {
  return (
    <label
      className={cx(
        'flex h-12 items-center gap-2 rounded-control bg-surface pr-1.5 pl-4 ring-1 ring-inset ring-border transition-colors transition-base focus-within:ring-2 focus-within:ring-focus',
        !added && value === '' && 'text-fg-subtle',
      )}
    >
      {isPlatform(p) ? <Icon name={p} size="sm" className={added || value !== '' ? 'text-fg' : 'text-fg-subtle'} /> : null}
      <span aria-hidden className="text-fg-muted">@</span>
      <input
        ref={ref}
        aria-label={t('account.handleFor', { platform: platformName(p) })}
        placeholder={platformName(p)}
        autoComplete="off"
        autoCapitalize="none"
        spellCheck={false}
        value={value}
        onChange={(e) => onChange(e.target.value.replace(/^@/, ''))}
        onKeyDown={(e) => {
          if (e.key === 'Enter' && onEnter) {
            e.preventDefault();
            onEnter();
          }
        }}
        className="min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-fg-subtle"
      />
      <button
        type="button"
        disabled={disabled}
        onClick={onButton}
        aria-label={t(added ? 'account.removeHandle' : 'account.addHandle', { platform: platformName(p) })}
        className={cx(
          'tap grid size-9 shrink-0 place-items-center rounded-round outline-focus focus-visible:outline-2',
          added ? 'bg-surface-raised text-fg-muted' : 'bg-action-gradient text-action-fg',
        )}
      >
        <Icon name={added ? 'minus' : 'plus'} size="sm" />
      </button>
    </label>
  );
});
