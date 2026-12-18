import { t } from '@collabhub/i18n';
import { Banner, Button, CodeInput, Icon, SegmentedControl, Skeleton, TextField } from '@collabhub/ui';
import { AuthHeading, AuthPage } from '../auth/AuthPage';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { isPlatform, platformName, PLATFORMS, type Platform } from '../format';
import { useConfirmBrand, useJoinOptions, useRegisterBrand, useSubmitJoin } from './queries';

type Social = { platform: string; username: string };

/**
 * Joining (user decisions 2026-12-18). Creators ask with the least we need
 * to check them (name, email, city, handles, niches) and wait for a review;
 * approval emails their card. Brands register (business, name, email),
 * confirm the email with a code and start at once.
 */
export function JoinScreen({ onSent, onRegistered, onLogin, initialType = 'creator' }: { onSent: () => void; onRegistered: () => void; onLogin: () => void; initialType?: 'creator' | 'brand' }) {
  const [type, setType] = useState<'creator' | 'brand'>(initialType);

  return (
    <AuthPage long={type === 'creator'}>
      <div className="flex flex-col gap-8">
        <AuthHeading title={type === 'brand' ? t('join.brandTitle') : t('join.title')}>{type === 'brand' ? t('join.brandSubtitle') : t('join.subtitle')}</AuthHeading>

        <div className="flex flex-col gap-2">
          <span className="ch-caps px-1 text-2xs text-fg-muted">{t('join.iAm')}</span>
          <SegmentedControl
            block
            label={t('join.iAm')}
            value={type}
            onValueChange={setType}
            options={[
              { value: 'creator', label: t('join.creator') },
              { value: 'brand', label: t('join.brand') },
            ]}
          />
        </div>

        {type === 'creator' ? <CreatorForm onSent={onSent} /> : <BrandForm onRegistered={onRegistered} />}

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
  const [f, setF] = useState({ name: '', email: '', city: '' });
  const [socials, setSocials] = useState<Social[]>([{ platform: 'instagram', username: '' }]);
  const [niches, setNiches] = useState<number[]>([]);
  // One account per platform: a platform that is taken is not offered again.
  const platforms = (options.data?.platforms ?? [...PLATFORMS]).map(String);
  const taken = (p: string) => socials.some((s) => s.platform === p);
  const nextPlatform = platforms.find((p) => !taken(p));
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));
  const max = options.data?.max_niches ?? 4;

  const send = (e: FormEvent) => {
    e.preventDefault();
    submit.mutate({ ...f, socials: socials.filter((s) => s.username).map((s) => ({ platform: s.platform, username: s.username })), niche_ids: niches }, { onSuccess: onSent });
  };

  return (
    <form onSubmit={send} className="flex flex-col gap-6">
      <TextField label={t('join.name')} icon="user" value={f.name} onChange={set('name')} required autoComplete="name" />
      <TextField label={t('join.email')} icon="mail" type="email" value={f.email} onChange={set('email')} required autoComplete="email" />
      <TextField label={t('join.city')} icon="pin" value={f.city} onChange={set('city')} required />

      <fieldset className="flex flex-col gap-3">
        <legend className="mb-1 ch-caps px-1 text-2xs text-fg-muted">{t('join.platforms')}</legend>
        <p className="px-1 text-sm text-fg-muted">{t('join.platformsHint')}</p>
        {socials.map((s, i) => (
          <div key={i} className="flex flex-col gap-3 rounded-lg bg-surface-raised p-4 ring-1 ring-border">
            <div className="flex flex-wrap gap-2" role="group" aria-label={t('join.platform')}>
              {platforms.filter((p) => p === s.platform || !taken(p)).map((p) => (
                <button
                  key={String(p)}
                  type="button"
                  aria-pressed={s.platform === p}
                  onClick={() => setSocials((l) => l.map((x, j) => (j === i ? { ...x, platform: String(p) } : x)))}
                  className="ch-caps flex grow items-center justify-center gap-2 rounded-control bg-transparent px-4 py-2.5 text-center text-xs text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
                >
                  {isPlatform(String(p)) ? <Icon name={String(p) as Platform} size="sm" /> : null}
                  {platformName(String(p))}
                </button>
              ))}
            </div>
            <TextField label={t('join.account')} icon="at" value={s.username} onChange={(e) => setSocials((l) => l.map((x, j) => (j === i ? { ...x, username: e.target.value } : x)))} />
          </div>
        ))}
        {nextPlatform ? (
          <Button variant="secondary" size="sm" onClick={() => setSocials((l) => [...l, { platform: nextPlatform, username: '' }])}>
            {t('join.addPlatform')}
          </Button>
        ) : null}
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
              className="ch-caps grow rounded-control bg-transparent px-4 py-2.5 text-center text-xs text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 disabled:opacity-40 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
            >
              {n.name}
            </button>
          ))}
        </div>
        <p className="px-1 text-sm text-fg-muted">{t('join.nichesHint', { max })}</p>
      </fieldset>

      {submit.isError ? <Banner>{errorMessage(submit.error)}</Banner> : null}
      <Button type="submit" size="lg" disabled={submit.isPending || niches.length === 0}>
        {submit.isPending ? t('join.sending') : t('join.submit')}
      </Button>
    </form>
  );
}

function BrandForm({ onRegistered }: { onRegistered: () => void }) {
  const register = useRegisterBrand();
  const confirm = useConfirmBrand();
  const [f, setF] = useState({ business_name: '', name: '', email: '' });
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const [wrong, setWrong] = useState(0);
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));

  const send = (e?: FormEvent) => {
    e?.preventDefault();
    register.mutate(f, { onSuccess: () => { setCode(''); setSent(true); } });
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
      <TextField label={t('join.businessName')} icon="star" value={f.business_name} onChange={set('business_name')} required autoComplete="organization" />
      <TextField label={t('join.name')} icon="user" value={f.name} onChange={set('name')} required autoComplete="name" />
      <TextField label={t('join.email')} icon="mail" type="email" value={f.email} onChange={set('email')} required autoComplete="email" />
      {register.isError ? <Banner>{errorMessage(register.error)}</Banner> : null}
      <Button type="submit" size="lg" disabled={register.isPending}>
        {t('join.register')}
      </Button>
    </form>
  );
}
