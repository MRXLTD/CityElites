import { useLayoutEffect, useRef, type KeyboardEvent } from 'react';

/**
 * Where a message is written; it grows with its lines. Enter sends it (the form around it),
 * Shift+Enter or Ctrl+Enter begins a new line (user decision 2026-12-30). A phone's own
 * keyboard has neither: there Return stays a new line and the round button sends.
 */
export function MessageField({ value, onChange, label, maxLength }: { value: string; onChange: (value: string) => void; label: string; maxLength: number }) {
  const field = useRef<HTMLTextAreaElement>(null);
  useLayoutEffect(() => {
    const el = field.current;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${el.scrollHeight}px`;
  }, [value]);
  const keys = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key !== 'Enter' || e.shiftKey || e.nativeEvent.isComposing || window.matchMedia('(pointer: coarse)').matches) return;
    e.preventDefault();
    const el = e.currentTarget;
    if (!e.ctrlKey && !e.metaKey) {
      if (value.trim()) el.form?.requestSubmit();
      return;
    }
    if (value.length >= maxLength) return;
    // Browsers do nothing on Ctrl+Enter by themselves.
    el.setRangeText('\n', el.selectionStart, el.selectionEnd, 'end');
    onChange(el.value);
  };
  return (
    <textarea
      ref={field}
      value={value}
      onChange={(e) => onChange(e.target.value)}
      onKeyDown={keys}
      rows={1}
      maxLength={maxLength}
      aria-label={label}
      placeholder={label}
      className="max-h-32 min-h-11 flex-1 resize-none bg-transparent px-2 py-2.5 text-base text-fg outline-none placeholder:text-fg-subtle"
    />
  );
}
