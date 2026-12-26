import { t } from '@collabhub/i18n';
import { Icon, TextField, cx, type TextFieldProps } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { errorMessage, fieldError } from '../errors';
import { PhoneField } from './PhoneField';
import { useUpdateAccount } from './queries';
import { useSaved } from './useSaved';

/** A short "Saved" beside what was just changed; its place is always kept, so nothing moves. */
export function SavedMark({ on, className }: { on: boolean; className?: string }) {
  return (
    <span role="status" className={cx('flex h-4 items-center gap-1 text-xs text-accent', className)}>
      {on ? (
        <>
          <Icon name="check" size="sm" />
          {t('account.saved')}
        </>
      ) : null}
    </span>
  );
}

/**
 * One line of Your profile, saved when it is left (user decision 2026-12-25).
 * What somebody is typing is never replaced by an answer that comes meanwhile,
 * and a page left in the middle of a word saves that too.
 */
export function SavedField({
  name,
  value,
  required,
  phone,
  ...rest
}: { name: string; value: string; /** Left empty, the old value comes back. */ required?: boolean; phone?: boolean } & Pick<TextFieldProps, 'label' | 'icon' | 'hint' | 'autoComplete'>) {
  const update = useUpdateAccount();
  const { saved, error, run } = useSaved();
  const [text, setText] = useState(value);
  const now = useRef({ text, value, busy: false });
  now.current.text = text;

  useEffect(() => {
    // The server's own way of writing it, unless it was changed again since.
    if (now.current.text === now.current.value) setText(value);
    now.current.value = value;
  }, [value]);

  const leave = async () => {
    const next = now.current.text.trim();
    if (next === now.current.value || now.current.busy) return;
    if (next === '' && required) return setText(now.current.value);
    now.current.busy = true;
    const ok = await run(() => update.mutateAsync({ [name]: next === '' ? null : next }));
    now.current.busy = false;
    // Left again while the last one was on its way.
    if (ok && now.current.text.trim() !== next && !document.activeElement?.closest(`[data-field="${name}"]`)) void leave();
  };
  const last = useRef(leave);
  last.current = leave;
  useEffect(() => () => void last.current(), []);

  const problem = error ? (fieldError(error, name) ?? errorMessage(error)) : undefined;
  const shared = { label: rest.label, hint: rest.hint, error: problem };
  return (
    <div
      data-field={name}
      className="relative"
      onBlur={(e) => {
        // Between the country and the number is still inside.
        if (!e.currentTarget.contains(e.relatedTarget)) void leave();
      }}
    >
      {phone ? (
        <PhoneField {...shared} value={text} onChange={setText} />
      ) : (
        <TextField
          {...shared}
          icon={rest.icon}
          autoComplete={rest.autoComplete}
          value={text}
          onChange={(e) => setText(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === 'Enter') e.currentTarget.blur();
          }}
        />
      )}
      <SavedMark on={saved} className="absolute top-0 right-1" />
    </div>
  );
}
