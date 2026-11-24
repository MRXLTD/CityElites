import { t } from '@collabhub/i18n';
import { Banner, Button, FileField, Icon, SegmentedControl, Skeleton, TextArea, TextField } from '@collabhub/ui';
import { AuthHeading, AuthPage } from '../auth/AuthPage';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { isPlatform, platformName, PLATFORMS, type Platform } from '../format';
import { useJoinOptions, useSubmitJoin, type JoinForm } from './queries';

type Social = { platform: string; username: string };

export function JoinScreen({ onSent, onLogin, initialType = 'creator' }: { onSent: () => void; onLogin: () => void; initialType?: 'creator' | 'brand' }) {
  const options = useJoinOptions();
  const submit = useSubmitJoin();
  const [type, setType] = useState<'creator' | 'brand'>(initialType);
  const [f, setF] = useState({ name: '', email: '', city: '', why: '', handle: '', business_name: '', phone: '', website: '', registration_number: '' });
  const [socials, setSocials] = useState<Social[]>([{ platform: 'instagram', username: '' }]);
  const [niches, setNiches] = useState<number[]>([]);
  const [proof, setProof] = useState<File | null>(null);
  // One account per platform: a platform that is taken is not offered again.
  const platforms = (options.data?.platforms ?? [...PLATFORMS]).map(String);
  const taken = (p: string) => socials.some((s) => s.platform === p);
  const nextPlatform = platforms.find((p) => !taken(p));
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));

  const send = (e: FormEvent) => {
    e.preventDefault();
    const base: JoinForm = { type, name: f.name, email: f.email, city: f.city, why: f.why };
    const body: JoinForm =
      type === 'creator'
        ? { ...base, handle: f.handle, socials: socials.filter((s) => s.username).map((s) => ({ platform: s.platform, username: s.username })), niche_ids: niches, proof }
        : { ...base, business_name: f.business_name, phone: f.phone, website: f.website, registration_number: f.registration_number };
    submit.mutate(body, { onSuccess: onSent });
  };

  return (
    <AuthPage long>
      <div className="flex flex-col gap-8">
        <AuthHeading title={t('join.title')}>{t('join.subtitle')}</AuthHeading>

          <form onSubmit={send} className="flex flex-col gap-6">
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

            <TextField label={type === 'brand' ? t('join.contactName') : t('join.name')} icon="user" value={f.name} onChange={set('name')} required autoComplete="name" />
            <TextField label={t('join.email')} icon="mail" type="email" value={f.email} onChange={set('email')} required autoComplete="email" />

            {type === 'creator' ? (
              <>
                <TextField label={t('join.handle')} icon="user" hint={t('join.handleHint')} value={f.handle} onChange={set('handle')} required maxLength={30} />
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
                        onClick={() => setNiches((l) => (l.includes(n.id) ? l.filter((x) => x !== n.id) : [...l, n.id]))}
                        className="ch-caps grow rounded-control bg-transparent px-4 py-2.5 text-center text-xs text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
                      >
                        {n.name}
                      </button>
                    ))}
                  </div>
                </fieldset>

                <FileField label={t('join.proof')} hint={t('join.proofHint')} accept="image/png,image/jpeg,image/webp" onChange={(e) => setProof(e.target.files?.[0] ?? null)} />
              </>
            ) : (
              <>
                <TextField label={t('join.businessName')} icon="star" value={f.business_name} onChange={set('business_name')} required />
                <TextField label={t('join.phone')} icon="phone" type="tel" value={f.phone} onChange={set('phone')} required />
                <TextField label={t('join.city')} icon="pin" value={f.city} onChange={set('city')} required />
                <TextField label={t('join.website')} icon="link" type="url" value={f.website} onChange={set('website')} />
                <TextField label={t('join.registration')} icon="lock" value={f.registration_number} onChange={set('registration_number')} />
              </>
            )}

            <TextArea label={t('join.why')} hint={t('join.whyHint', { count: options.data?.why_min ?? 20 })} value={f.why} onChange={set('why')} maxLength={options.data?.why_max ?? 500} required />

            {submit.isError ? <Banner>{errorMessage(submit.error)}</Banner> : null}
            <Button type="submit" size="lg" disabled={submit.isPending}>
              {submit.isPending ? t('join.sending') : t('join.submit')}
            </Button>
          </form>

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
