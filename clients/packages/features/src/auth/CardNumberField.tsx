import { TextField, type TextFieldProps } from '@collabhub/ui';

/**
 * "1234 5678" while it is typed: the space comes right after the fourth digit
 * (user decision 2026-12-26). Deleting that space takes the digit before it too,
 * or it would come back at once.
 */
export function cardNumber(typed: string, before = ''): string {
  let digits = typed.replace(/\D/g, '').slice(0, 8);
  if (before.endsWith(' ') && typed === before.trimEnd()) digits = digits.slice(0, -1);
  return digits.length >= 4 ? `${digits.slice(0, 4)} ${digits.slice(4)}` : digits;
}

/** Every field for a Member card's number. */
export function CardNumberField({ value, onChange, ...rest }: { value: string; onChange: (value: string) => void } & Omit<TextFieldProps, 'value' | 'onChange'>) {
  return <TextField inputMode="numeric" autoComplete="off" placeholder="0000 0000" {...rest} value={value} onChange={(e) => onChange(cardNumber(e.target.value, value))} />;
}
