import { TextArea } from '@collabhub/ui';

/** A few words with a limit; the block around it saves them. */
export function CountedText({ label, hint, value, onChange, max, rows, error, oneLine }: { label: string; hint: string; value: string; onChange: (value: string) => void; max: number; rows: number; error?: string; oneLine?: boolean }) {
  return (
    <div className="relative">
      <TextArea label={label} rows={rows} maxLength={max} value={value} onChange={(e) => onChange(oneLine ? e.target.value.replace(/\n/g, ' ') : e.target.value)} hint={hint} error={error} />
      <span aria-hidden="true" className="absolute right-1 bottom-0 text-xs text-fg-muted">{`${value.length} / ${max}`}</span>
    </div>
  );
}
