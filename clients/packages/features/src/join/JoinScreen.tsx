import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, CodeInput, DateField, Icon, Skeleton, TextField } from '@collabhub/ui';
import { AuthHeading, AuthPage } from '../auth/AuthPage';
import { useRef, useState, type FormEvent } from 'react';
import { HandleRow } from '../account/HandleRow';
import { errorMessage, fieldError } from '../errors';
import { PLATFORMS } from '../format';
import { usePriceList } from '../plans/queries';
import { LegalNote } from '../site/LegalNote';
import { CityField } from './CityField';
import { useConfirmBrand, useJoinOptions, useRegisterBrand, useSubmitJoin } from './queries';

type Social = { platform: string; username: string };

/**
 * Joining: two separate pages (user decisions 2026-12-18 and 2026-12-25), no
 * switch between them. `/join`: creators ask with the least we need to check
 * them (name, email, city, birthday, handles, niches) and wait for a review;
 * approval emails their card. `/join/brand`: brands register, confirm the
 * email with a code and set up their account at once; publishing and inviting
 * wait until our team has looked at them.
 */
export function JoinScreen({ onSent, onRegistered, onLogin, type = 'creator', from }: { onSent: () => void; onRegistered: () => void; onLogin: () => void; type?: 'creator' | 'brand'; /** Whose link they came with. */ from?: string }) {
  return (
    <AuthPage long={type === 'creator'}>
      <div className="flex flex-col gap-8">
        <AuthHeading title={type === 'brand' ? t('join.brandTitle') : t('join.title')}>{type === 'brand' ? t('join.brandSubtitle') : t('join.subtitle')}</AuthHeading>

        {type === 'creator' ? <CreatorForm onSent={onSent} /> : <BrandForm from={from} onRegistered={onRegistered} />}

        <p className="text-sm text-fg-muted">
          {t('join.haveAccount')}{' '}
          <button type="button" onClick={onLogin} className="text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
            {t('join.login')}
          </button>
        </p>
      </div>
    </AuthPage>
  );
}

function CreatorForm({ onSent }: { onSent: () => void }) {
  const options = useJoinOptions();
  const submit = useSubmitJoin();
  const [f, setF] = useState({ name: '', email: '', city: '', born_on: '' });
  // Every platform listed once; empty = not added (user decision 2026-12-18).
  const [handles, setHandles] = useState<Record<string, string>>({});
  const inputs = useRef<Record<string, HTMLInputElement | null>>({});
  const [niches, setNiches] = useState<number[]>([]);
  const platforms = (options.data?.platforms ?? [...PLATFORMS]).map(String);
  const clean = (v: string) => v.trim().replace(/^@/, '');
  const socials: Social[] = platforms.filter((p) => clean(handles[p] ?? '') !== '').map((p) => ({ platform: p, username: clean(handles[p] ?? '') }));
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));
  const max = options.data?.max_niches ?? 4;

  const send = (e: FormEvent) => {
    e.preventDefault();
    submit.mutate({ ...f, socials, niche_ids: niches }, { onSuccess: onSent });
  };

  return (
    <form onSubmit={send} className="flex flex-col gap-6">
      <TextField label={t('join.name')} icon="user" value={f.name} onChange={set('name')} required autoComplete="name" />
      <TextField label={t('join.email')} icon="mail" type="email" value={f.email} onChange={set('email')} required autoComplete="email" />
      <CityField value={f.city} onChange={(city) => setF((x) => ({ ...x, city }))} />
      <DateField label={t('join.birthday')} hint={t('join.birthdayHint')} wrong={t('common.dateWrong')} min="1900-01-02" value={f.born_on} onChange={(born_on) => setF((v) => ({ ...v, born_on }))} error={fieldError(submit.error, 'born_on')} required autoComplete="bday" />

      <fieldset className="flex flex-col gap-3">
        <legend className="mb-1 ch-caps px-1 text-2xs text-fg-muted">{t('join.platforms')}</legend>
        <p className="px-1 text-sm text-fg-muted">{t('join.platformsHint')}</p>
        <ul className="flex flex-col gap-3">
          {platforms.map((p) => {
            const value = handles[p] ?? '';
            const added = clean(value) !== '';
            return (
              <li key={p}>
                <HandleRow
                  ref={(el) => {
                    inputs.current[p] = el;
                  }}
                  platform={p}
                  value={value}
                  added={added}
                  onChange={(v) => setHandles((h) => ({ ...h, [p]: v }))}
                  onButton={() => (added ? setHandles((h) => ({ ...h, [p]: '' })) : inputs.current[p]?.focus())}
                />
              </li>
            );
          })}
        </ul>
      </fieldset>

      <fieldset className="flex flex-col gap-3">
        <legend className="mb-1 ch-caps px-1 text-2xs text-fg-muted">{t('join.niches')}</legend>
        {options.isPending ? <Skeleton className="h-10 rounded-md" /> : null}
        <div className="flex flex-wrap gap-2">
          {options.data?.niches.map((n) => (
            <button
              key={n.id}
              type="button"
              aria-pressed={niches.includes(n.id)}
              disabled={!niches.includes(n.id) && niches.length >= max}
              onClick={() => setNiches((l) => (l.includes(n.id) ? l.filter((x) => x !== n.id) : [...l, n.id]))}
              className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-center text-xs text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 disabled:opacity-40 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
            >
              {n.name}
            </button>
          ))}
        </div>
        <p className="px-1 text-sm text-fg-muted">{t('join.nichesHint', { max })}</p>
      </fieldset>

      {submit.isError && !fieldError(submit.error, 'born_on') ? <Banner>{errorMessage(submit.error)}</Banner> : null}
      <LegalNote text="join.privacy" />
      <Button type="submit" size="lg" disabled={submit.isPending || niches.length === 0 || socials.length === 0}>
        {submit.isPending ? t('join.sending') : t('join.submit')}
      </Button>
    </form>
  );
}

/** Who brings them in, and what a new brand starts with; nothing at all when neither is anything. */
function BrandStart({ from }: { from?: string }) {
  const list = usePriceList(from);
  const by = list.data?.referral;
  const start = list.data?.welcome;
  if (!by && !start) return null;
  return (
    <div className="flex items-center gap-4 rounded-lg bg-surface p-4 ring-1 ring-border">
      {by ? <Avatar name={by.name} src={by.image_url ?? undefined} /> : <Icon name="gem" className="text-accent" />}
      <div className="flex min-w-0 flex-col gap-1">
        {by ? <p className="font-display">{t('join.invitedBy', { name: by.name })}</p> : null}
        {start ? <p className="text-sm text-fg-muted">{start.months === 1 ? t('join.startOne', { plan: start.plan }) : t('join.start', { months: start.months, plan: start.plan })}</p> : null}
        {by ? <p className="text-sm text-fg-muted">{by.months === 1 ? t('join.bothOne') : t('join.both', { months: by.months })}</p> : null}
      </div>
    </div>
  );
}

function BrandForm({ from, onRegistered }: { from?: string; onRegistered: () => void }) {
  const register = useRegisterBrand();
  const confirm = useConfirmBrand();
  const [f, setF] = useState({ business_name: '', name: '', email: '' });
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const [wrong, setWrong] = useState(0);
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));

  const send = (e?: FormEvent) => {
    e?.preventDefault();
    register.mutate(from ? { ...f, from } : f, { onSuccess: () => { setCode(''); setSent(true); } });
  };

  if (sent) {
    return (
      <div className="ch-step-in flex flex-col gap-6">
        <p className="text-fg-muted">{t('join.codeSent', { email: f.email })}</p>
        {confirm.error ? <Banner>{errorMessage(confirm.error)}</Banner> : null}
        <CodeInput
          key={wrong}
          label={t('join.codeLabel')}
          value={code}
          onChange={setCode}
          onComplete={(value) => confirm.mutate({ email: f.email, code: value }, { onSuccess: onRegistered, onError: () => { setWrong((n) => n + 1); setCode(''); } })}
          disabled={confirm.isPending}
          invalid={wrong > 0 && code === ''}
          focusOnMount
        />
        <p className="text-center text-sm text-fg-muted" aria-live="polite">
          {confirm.isPending ? <span className="text-accent">{t('join.opening')}</span> : (
            <button type="button" disabled={register.isPending} onClick={() => send()} className="text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
              {t('auth.resend')}
            </button>
          )}
        </p>
        <Button variant="secondary" size="lg" arrow={false} onClick={() => setSent(false)}>
          {t('join.changeDetails')}
        </Button>
      </div>
    );
  }

  return (
    <form onSubmit={send} className="flex flex-col gap-6">
      <BrandStart from={from} />
      <TextField label={t('join.businessName')} icon="star" value={f.business_name} onChange={set('business_name')} required autoComplete="organization" />
      <TextField label={t('join.name')} icon="user" value={f.name} onChange={set('name')} required autoComplete="name" />
      <TextField label={t('join.email')} icon="mail" type="email" value={f.email} onChange={set('email')} required autoComplete="email" />
      {register.isError ? <Banner>{errorMessage(register.error)}</Banner> : null}
      <LegalNote text="join.privacy" />
      <Button type="submit" size="lg" disabled={register.isPending}>
        {t('join.register')}
      </Button>
    </form>
  );
}
