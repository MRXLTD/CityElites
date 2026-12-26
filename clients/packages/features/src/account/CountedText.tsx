import { TextArea } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { SavedMark } from './SavedField';
import { useSaveAbout, type AboutInput } from './aboutQueries';
import { useSaved } from './useSaved';

/** A few words with a limit, saved when the field is left, like every line of Your profile. */
export function CountedText({ name, label, hint, value, max, rows }: { name: 'intro' | 'more'; label: string; hint: string; value: string; max: number; rows: number }) {
  const save = useSaveAbout();
  const { saved, error, run } = useSaved();
  const [text, setText] = useState(value);
  const now = useRef({ text, value });
  now.current.text = text;
  useEffect(() => {
    if (now.current.text === now.current.value) setText(value);
    now.current.value = value;
  }, [value]);

  const leave = () => {
    if (now.current.text.trim() === now.current.value) return;
    void run(() => save.mutateAsync({ [name]: now.current.text.trim() || null } as AboutInput));
  };
  const last = useRef(leave);
  last.current = leave;
  useEffect(() => () => last.current(), []);

  return (
    <div className="relative">
      <TextArea label={label} rows={rows} maxLength={max} value={text} onChange={(e) => setText(name === 'intro' ? e.target.value.replace(/\n/g, ' ') : e.target.value)} onBlur={leave} hint={hint} error={error ? errorMessage(error) : undefined} />
      <span aria-hidden="true" className="absolute right-1 bottom-0 text-xs text-fg-muted">{`${text.length} / ${max}`}</span>
      <SavedMark on={saved} className="absolute top-0 right-1" />
    </div>
  );
}
