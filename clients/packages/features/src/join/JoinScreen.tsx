import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, CodeInput, DateField, Icon, Skeleton, TextField } from '@collabhub/ui';
import { AuthHeading, AuthPage } from '../auth/AuthPage';
import { useState, type FormEvent, type ReactNode } from 'react';
import { SocialFields, toSocials, type Handles } from '../account/SocialFields';
import { errorMessage, fieldError } from '../errors';
import { PLATFORMS } from '../format';
import { usePriceList } from '../plans/queries';
import { LegalNote } from '../site/LegalNote';
import { LanguagePicker } from '../account/LanguagePicker';
import { CityField, type ChosenCity } from './CityField';
import { useAskAgainWith, useConfirmJoin, useJoinOptions, useMyRequest, useRegisterBrand, useSubmitJoin, type CreatorForm as CreatorFields } from './queries';

/**
 * Joining: two separate pages, no switch between them. `/join`: creators ask
 * with the least we need to check them. `/join/brand`: brands register. Both
 * confirm their email with a code, which opens their account (user decision
 * 2026-12-30): a creator's waits under review, a brand sets itself up first.
 */
export function JoinScreen({ onIn, onLogin, type = 'creator', from }: { /** Signed in: under review, or the first setup. */ onIn: () => void; onLogin: () => void; type?: 'creator' | 'brand'; /** Whose link they came with. */ from?: string }) {
  return (
    <AuthPage long>
      <div className="flex flex-col gap-8">
        <AuthHeading title={type === 'brand' ? t('join.brandTitle') : t('join.title')}>{type === 'brand' ? t('join.brandSubtitle') : t('join.subtitle')}</AuthHeading>

        {type === 'creator' ? <CreatorJoin onIn={onIn} /> : <BrandForm from={from} onIn={onIn} />}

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

/** A creator we could not take asks again, with what they said the last time filled in. */
export function AskAgainForm({ onSent }: { onSent: () => void }) {
  const mine = useMyRequest();
  const options = useJoinOptions();
  const send = useAskAgainWith();
  if (!mine.data || !options.data) return mine.error ? <Banner>{errorMessage(mine.error)}</Banner> : <Skeleton className="h-40 rounded-lg" />;
  const m = mine.data;
  const here = m.city && options.data.countries.some((c) => c.code === m.city?.country_code) ? m.city : null;
  return (
    <CreatorForm
      start={{ name: m.name, born_on: m.born_on ?? '', country: here?.country_code ?? '', city: here ? { id: here.id, name: here.name } : null, handles: Object.fromEntries(m.socials.map((s) => [s.platform, s.username])), languages: m.languages, niches: m.niche_ids }}
      busy={send.isPending}
      error={send.error}
      onSend={(form) => send.mutate(form, { onSuccess: onSent })}
    />
  );
}

function CreatorJoin({ onIn }: { onIn: () => void }) {
  const submit = useSubmitJoin();
  const [email, setEmail] = useState('');
  const [form, setForm] = useState<CreatorFields | null>(null);
  const [sent, setSent] = useState(false);
  const send = (fields: CreatorFields) => { setForm(fields); submit.mutate({ ...fields, email }, { onSuccess: () => setSent(true) }); };

  return (
    <>
      {sent && form ? <CodeStep email={email} busy={submit.isPending} onAgain={() => send(form)} onBack={() => setSent(false)} onIn={onIn} /> : null}
      {/* Kept while the code is entered: Change details brings everything back as it was. */}
      <div hidden={sent}>
        <CreatorForm busy={submit.isPending} error={submit.error} onSend={send} note={<LegalNote text="join.privacy" />}>
          <TextField label={t('join.email')} icon="mail" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoComplete="email" />
        </CreatorForm>
      </div>
    </>
  );
}

type Start = { name: string; born_on: string; country: string; city: ChosenCity | null; handles: Handles; languages: string[]; niches: number[] };

function CreatorForm({ start, busy, error, onSend, note, children }: { start?: Start; busy: boolean; error: unknown; onSend: (form: CreatorFields) => void; note?: ReactNode; /** Below the name. */ children?: ReactNode }) {
  const options = useJoinOptions();
  const [name, setName] = useState(start?.name ?? '');
  const [born_on, setBorn] = useState(start?.born_on ?? '');
  const [chosen, setCountry] = useState(start?.country ?? '');
  const [city, setCity] = useState<ChosenCity | null>(start?.city ?? null);
  // Every platform listed once; empty = not added (user decision 2026-12-18).
  const [handles, setHandles] = useState<Handles>(start?.handles ?? {});
  const [languages, setLanguages] = useState<string[]>(start?.languages ?? []);
  const [niches, setNiches] = useState<number[]>(start?.niches ?? []);
  const country = chosen || (options.data?.countries[0]?.code ?? '');
  const platforms = (options.data?.platforms ?? [...PLATFORMS]).map(String);
  const socials = toSocials(platforms, handles);
  const max = options.data?.max_niches ?? 4;
  const least = options.data?.min_platforms ?? 2;

  const send = (e: FormEvent) => {
    e.preventDefault();
    if (city) onSend({ name, born_on, city_id: city.id, socials, languages, niche_ids: niches });
  };

  return (
    <form onSubmit={send} className="flex flex-col gap-6">
      <TextField label={t('join.name')} placeholder={t('account.namePlaceholder')} icon="user" value={name} onChange={(e) => setName(e.target.value)} required minLength={2} autoComplete="name" />
      {children}
      <CityField country={country} city={city} onChange={(c, x) => { setCountry(c); setCity(x); }} />
      <DateField label={t('join.birthday')} hint={t('join.birthdayHint')} wrong={t('common.dateWrong')} min="1900-01-02" value={born_on} onChange={setBorn} error={fieldError(error, 'born_on')} required autoComplete="bday" />

      <fieldset className="flex flex-col gap-3">
        <legend className="mb-1 flex w-full items-baseline justify-between px-1 text-fg-muted">
          <span className="ch-caps text-2xs">{t('join.platforms')}</span>
          <span className="text-sm">{t('join.atLeast', { n: least })}</span>
        </legend>
        <SocialFields platforms={platforms} handles={handles} onChange={setHandles} />
        <p className="px-1 text-sm text-fg-muted">{t('join.platformsHint')}</p>
      </fieldset>

      <fieldset className="flex flex-col gap-3">
        <legend className="mb-2 ch-caps px-1 text-2xs text-fg-muted">{t('join.languages')}</legend>
        <LanguagePicker languages={options.data?.languages ?? []} chosen={languages} max={options.data?.max_languages ?? 8} onChange={setLanguages} />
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
              className="ch-caps rounded-control ch-chip px-4 py-2.5 text-center text-xs outline-focus focus-visible:outline-2 disabled:opacity-40"
            >
              {n.name}
            </button>
          ))}
        </div>
        <p className="px-1 text-sm text-fg-muted">{t('join.nichesHint', { max })}</p>
      </fieldset>

      {error && !fieldError(error, 'born_on') ? <Banner>{errorMessage(error)}</Banner> : null}
      {note}
      <Button type="submit" size="lg" disabled={busy || !city || niches.length === 0 || languages.length === 0 || socials.length < least}>
        {busy ? t('join.sending') : t('join.submit')}
      </Button>
    </form>
  );
}

/** The emailed code opens the account and signs in. */
function CodeStep({ email, busy, onAgain, onBack, onIn }: { email: string; busy: boolean; onAgain: () => void; onBack: () => void; onIn: () => void }) {
  const confirm = useConfirmJoin();
  const [code, setCode] = useState('');
  const [wrong, setWrong] = useState(0);
  return (
    <div className="ch-step-in flex flex-col gap-6">
      <p className="text-fg-muted">{t('join.codeSent', { email })}</p>
      {confirm.error ? <Banner>{errorMessage(confirm.error)}</Banner> : null}
      <CodeInput
        key={wrong}
        label={t('join.codeLabel')}
        value={code}
        onChange={setCode}
        onComplete={(value) => confirm.mutate({ email, code: value }, { onSuccess: onIn, onError: () => { setWrong((n) => n + 1); setCode(''); } })}
        disabled={confirm.isPending || confirm.isSuccess}
        invalid={wrong > 0 && code === ''}
        focusOnMount
      />
      <p className="text-center text-sm text-fg-muted" aria-live="polite">
        {confirm.isPending || confirm.isSuccess ? <span className="text-accent">{t('join.opening')}</span> : (
          <button type="button" disabled={busy} onClick={() => { setCode(''); onAgain(); }} className="text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
            {t('auth.resend')}
          </button>
        )}
      </p>
      <Button variant="secondary" size="lg" arrow={false} onClick={onBack}>
        {t('join.changeDetails')}
      </Button>
    </div>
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

function BrandForm({ from, onIn }: { from?: string; onIn: () => void }) {
  const register = useRegisterBrand();
  const options = useJoinOptions();
  const [f, setF] = useState({ business_name: '', name: '', email: '' });
  const [chosen, setCountry] = useState('');
  const [city, setCity] = useState<ChosenCity | null>(null);
  const [sent, setSent] = useState(false);
  const country = chosen || (options.data?.countries[0]?.code ?? '');
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));
  const send = () => { if (city) register.mutate({ ...f, city_id: city.id, ...(from ? { from } : {}) }, { onSuccess: () => setSent(true) }); };

  if (sent) return <CodeStep email={f.email} busy={register.isPending} onAgain={send} onBack={() => setSent(false)} onIn={onIn} />;

  return (
    <form onSubmit={(e) => { e.preventDefault(); send(); }} className="flex flex-col gap-6">
      <BrandStart from={from} />
      <TextField label={t('join.name')} placeholder={t('account.namePlaceholder')} icon="user" value={f.name} onChange={set('name')} required minLength={2} autoComplete="name" />
      <TextField label={t('join.businessName')} icon="star" value={f.business_name} onChange={set('business_name')} required minLength={2} autoComplete="organization" />
      <TextField label={t('join.email')} icon="mail" type="email" value={f.email} onChange={set('email')} required autoComplete="email" />
      <CityField country={country} city={city} onChange={(c, x) => { setCountry(c); setCity(x); }} />
      {register.isError ? <Banner>{errorMessage(register.error)}</Banner> : null}
      <LegalNote text="join.privacy" />
      <Button type="submit" size="lg" disabled={register.isPending || !city}>
        {t('join.register')}
      </Button>
    </form>
  );
}
