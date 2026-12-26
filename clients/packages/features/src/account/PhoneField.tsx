import { t } from '@collabhub/i18n';
import { Icon, cx } from '@collabhub/ui';
import { useId, useState } from 'react';
import { COUNTRIES, homeCountry, joinPhone, splitPhone, type Country } from './countries';

/** A phone number: the country with its code, then the rest (user decision 2026-12-25). `value` always has the plus. */
export function PhoneField({ label, value, onChange, error, hint }: { label: string; value: string; onChange: (value: string) => void; error?: string; hint?: string }) {
  const id = useId();
  const [iso, setIso] = useState<string>();
  const { country: saved, rest } = splitPhone(value, iso);
  const country: Country = saved ?? COUNTRIES.find((c) => c.iso === iso) ?? homeCountry();
  // What is typed stays as typed (a leading 0, a lone digit) until the number changes from outside.
  const [typed, setTyped] = useState<string | null>(null);
  const shown = typed !== null && joinPhone(country, typed) === value ? typed : rest;

  return (
    <div role="group" aria-labelledby={`${id}-label`} className="flex flex-col gap-1.5">
      <span id={`${id}-label`} className="ch-caps px-1 text-2xs text-fg-muted">
        {label}
      </span>
      <div className={cx('flex h-12 items-center rounded-control bg-surface ring-1 ring-inset transition-colors transition-base focus-within:ring-2 focus-within:ring-focus', error ? 'ring-negative' : 'ring-border')}>
        <span className="relative flex h-full shrink-0 items-center gap-2 pl-4 pr-3 text-base text-fg">
          <Icon name="phone" size="sm" className="text-accent" />
          <span aria-hidden="true">+{country.dial}</span>
          <Icon name="chevron" size="sm" className="rotate-90 text-fg-muted" />
          {/* The system's own list lies over it, invisible: it can be searched by typing on every device. */}
          <select
            aria-label={t('account.phoneCountry')}
            value={country.iso}
            onChange={(e) => {
              const next = COUNTRIES.find((c) => c.iso === e.target.value)!;
              setIso(next.iso);
              onChange(joinPhone(next, shown));
            }}
            className="absolute inset-0 size-full cursor-pointer opacity-0"
          >
            {COUNTRIES.map((c) => (
              <option key={c.iso} value={c.iso}>
                {c.name} (+{c.dial})
              </option>
            ))}
          </select>
        </span>
        <span aria-hidden="true" className="h-6 w-px bg-border" />
        <input
          type="tel"
          inputMode="tel"
          autoComplete="tel-national"
          aria-label={t('account.phoneNumber')}
          aria-invalid={error ? true : undefined}
          aria-describedby={error || hint ? `${id}-hint` : undefined}
          value={shown}
          onChange={(e) => {
            // A whole number pasted or filled in brings its own country.
            const text = e.target.value;
            if (text.trim().startsWith('+')) {
              setTyped(null);
              return onChange(`+${text.replace(/\D/g, '')}`);
            }
            setTyped(text);
            setIso(country.iso);
            onChange(joinPhone(country, text));
          }}
          className="h-full min-w-0 flex-1 bg-transparent px-3 text-base text-fg outline-none"
        />
      </div>
      {error || hint ? (
        <p id={`${id}-hint`} className={cx('px-1 text-xs', error ? 'text-negative' : 'text-fg-muted')}>
          {error ?? hint}
        </p>
      ) : null}
    </div>
  );
}
