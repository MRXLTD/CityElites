import { t } from '@collabhub/i18n';
import { Banner, Button, Card, FileField, SegmentedControl, Skeleton, TextArea, TextField, Wordmark } from '@collabhub/ui';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useJoinOptions, useSubmitJoin, type JoinForm } from './queries';

type Social = { platform: string; username: string; followers: string };

export function JoinScreen({ onSent, onLogin, initialType = 'creator' }: { onSent: () => void; onLogin: () => void; initialType?: 'creator' | 'brand' }) {
  const options = useJoinOptions();
  const submit = useSubmitJoin();
  const [type, setType] = useState<'creator' | 'brand'>(initialType);
  const [f, setF] = useState({ name: '', email: '', city: '', why: '', handle: '', business_name: '', phone: '', website: '', registration_number: '' });
  const [socials, setSocials] = useState<Social[]>([{ platform: 'instagram', username: '', followers: '' }]);
  const [niches, setNiches] = useState<number[]>([]);
  const [proof, setProof] = useState<File | null>(null);
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));

  const send = (e: FormEvent) => {
    e.preventDefault();
    const base: JoinForm = { type, name: f.name, email: f.email, city: f.city, why: f.why };
    const body: JoinForm =
      type === 'creator'
        ? { ...base, handle: f.handle, socials: socials.filter((s) => s.username).map((s) => ({ platform: s.platform, username: s.username, followers: Number(s.followers) || 0 })), niche_ids: niches, proof }
        : { ...base, business_name: f.business_name, phone: f.phone, website: f.website, registration_number: f.registration_number };
    submit.mutate(body, { onSuccess: onSent });
  };

  return (
    <main className="bg-backdrop min-h-dvh px-5 md:px-8 py-10 pt-safe">
      <div className="mx-auto flex max-w-xl flex-col gap-6">
        <div>
          <Wordmark lead={t('app.wordmarkLead')} accent={t('app.wordmarkAccent')} />
          <h1 className="mt-12 font-display text-5xl ch-head leading-none tracking-tight lg:text-6xl">{t('join.title')}</h1>
          <p className="mt-3 text-sm leading-relaxed text-fg-muted">{t('join.subtitle')}</p>
        </div>

        <Card tone="list" padding="none" className="border-y-0">
          <form onSubmit={send} className="flex flex-col gap-5">
            <div className="flex items-center gap-3">
              <span className="text-sm font-display">{t('join.iAm')}</span>
              <div className="min-w-0 flex-1">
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
            </div>

            <TextField label={type === 'brand' ? t('join.contactName') : t('join.name')} icon="user" value={f.name} onChange={set('name')} required autoComplete="name" />
            <TextField label={t('join.email')} icon="mail" type="email" value={f.email} onChange={set('email')} required autoComplete="email" />

            {type === 'creator' ? (
              <>
                <TextField label={t('join.handle')} icon="user" hint={t('join.handleHint')} value={f.handle} onChange={set('handle')} required maxLength={30} />
                <TextField label={t('join.city')} icon="pin" value={f.city} onChange={set('city')} required />

                <fieldset className="flex flex-col gap-3">
                  <legend className="mb-1 ch-caps text-xs text-fg-muted">{t('join.platforms')}</legend>
                  {socials.map((s, i) => (
                    <div key={i} className="flex flex-col gap-3 rounded-lg bg-surface p-4 ring-1 ring-border">
                      <div className="flex flex-wrap gap-2" role="group" aria-label={t('join.platform')}>
                        {(options.data?.platforms ?? ['instagram', 'tiktok', 'youtube']).map((p) => (
                          <button
                            key={String(p)}
                            type="button"
                            aria-pressed={s.platform === p}
                            onClick={() => setSocials((l) => l.map((x, j) => (j === i ? { ...x, platform: String(p) } : x)))}
                            className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-xs text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
                          >
                            {String(p)[0]!.toUpperCase() + String(p).slice(1)}
                          </button>
                        ))}
                      </div>
                      <TextField label={t('join.account')} icon="at" value={s.username} onChange={(e) => setSocials((l) => l.map((x, j) => (j === i ? { ...x, username: e.target.value } : x)))} />
                      <TextField label={t('join.followers')} icon="user" type="number" min={1} value={s.followers} onChange={(e) => setSocials((l) => l.map((x, j) => (j === i ? { ...x, followers: e.target.value } : x)))} />
                    </div>
                  ))}
                  {socials.length < 3 ? (
                    <Button variant="secondary" size="sm" onClick={() => setSocials((l) => [...l, { platform: 'tiktok', username: '', followers: '' }])}>
                      {t('join.addPlatform')}
                    </Button>
                  ) : null}
                </fieldset>

                <fieldset className="flex flex-col gap-3">
                  <legend className="mb-1 ch-caps text-xs text-fg-muted">{t('join.niches')}</legend>
                  {options.isPending ? <Skeleton className="h-10 rounded-md" /> : null}
                  <div className="flex flex-wrap gap-2">
                    {options.data?.niches.map((n) => (
                      <button
                        key={n.id}
                        type="button"
                        aria-pressed={niches.includes(n.id)}
                        onClick={() => setNiches((l) => (l.includes(n.id) ? l.filter((x) => x !== n.id) : [...l, n.id]))}
                        className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-xs text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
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
        </Card>

        <p className="text-center text-sm text-fg-muted">
          {t('join.haveAccount')}{' '}
          <button type="button" onClick={onLogin} className="font-display text-accent outline-focus focus-visible:outline-2">
            {t('join.login')}
          </button>
        </p>
      </div>
    </main>
  );
}
