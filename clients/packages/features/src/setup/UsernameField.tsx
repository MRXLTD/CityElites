import { t } from '@collabhub/i18n';
import { TextField } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { useUsernameCheck, type useAccount } from '../account/queries';

type Account = NonNullable<ReturnType<typeof useAccount>['data']>;

/** As the server writes it: "@Mia.Travels" is mia-travels. */
export const cleanUsername = (typed: string) => typed.trimStart().toLowerCase().replace(/^@/, '').replace(/[\s._]+/g, '-');

/** The username they choose once, in the first setup (user decision 2026-12-26); the one we made for them is there already. */
export function useUsername(account: Account) {
  const own = account.user.username;
  const [value, setValue] = useState(own);
  const [asked, setAsked] = useState(own);
  useEffect(() => {
    const id = setTimeout(() => setAsked(value), 300);
    return () => clearTimeout(id);
  }, [value]);
  const same = value === own;
  const check = useUsernameCheck(asked, account.username_open && asked !== own && asked !== '');
  const answer = asked === value ? check.data : undefined;
  return {
    open: account.username_open,
    value,
    set: (typed: string) => setValue(cleanUsername(typed)),
    free: !same && answer?.problem === null,
    problem: same ? undefined : (answer?.problem ?? undefined),
    // Without an answer from the check, saving says what is wrong.
    ready: !account.username_open || same || (value !== '' && asked === value && (check.isError || answer?.problem === null)),
    changes: (account.username_open && !same ? { username: value } : {}) as Record<string, string>,
  };
}

export function UsernameField({ choice, error }: { choice: ReturnType<typeof useUsername>; error?: string }) {
  if (!choice.open) return null;
  const link = `${window.location.host.replace(/^www\./, '')}/${choice.value}`;
  return (
    <TextField
      label={t('setup.username')}
      icon="link"
      autoComplete="off"
      autoCapitalize="none"
      spellCheck={false}
      required
      value={choice.value}
      onChange={(e) => choice.set(e.target.value)}
      hint={t(choice.free ? 'setup.usernameFree' : 'setup.usernameHint', { link })}
      error={choice.problem ?? error}
    />
  );
}
