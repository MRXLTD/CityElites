import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Icon, PageHeader, Sheet, Skeleton, TextField, useToast } from '@collabhub/ui';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { isPlatform, platformName } from '../format';
import { CitiesSection } from './CitiesSection';
import { NichesSection } from './NichesSection';
import { useAccount, useDeleteAccount, useRequestEmail, useUpdateAccount, useUpdateSocials, useUploadPhoto, useVerifyEmail } from './queries';

function Section({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-2">
      <h2 className="ch-caps px-4 text-2xs text-fg-muted">{title}</h2>
      <Card className="flex flex-col gap-4">{children}</Card>
      {hint ? <p className="px-4 text-xs text-fg-muted">{hint}</p> : null}
    </section>
  );
}

/** Account Settings, as in the original app: photo, details, username, email, cities, socials, delete. */
export function AccountScreen({ onBack, onDeleted, onViewProfile }: { onBack?: () => void; onDeleted: () => void; onViewProfile?: (username: string) => void }) {
  const q = useAccount();
  const toast = useToast();
  const update = useUpdateAccount();
  const socials = useUpdateSocials();
  const photo = useUploadPhoto();
  const requestEmail = useRequestEmail();
  const verifyEmail = useVerifyEmail();
  const remove = useDeleteAccount();
  const fileRef = useRef<HTMLInputElement>(null);
  const [form, setForm] = useState<Record<string, string>>({});
  const [rows, setRows] = useState<{ platform: string; username: string; count?: { followers: number; verified: boolean } }[]>([]);
  const [emailOpen, setEmailOpen] = useState(false);
  const [newEmail, setNewEmail] = useState('');
  const [code, setCode] = useState('');
  const [sent, setSent] = useState<string | null>(null);
  const [delOpen, setDelOpen] = useState(false);
  const [password, setPassword] = useState('');

  const a = q.data;
  useEffect(() => {
    if (!a) return;
    setForm({
      name: a.user.name,
      known_as: a.known_as ?? '',
      business_name: a.business_name ?? '',
      contact_name: a.contact_name ?? '',
      contact_phone: a.contact_phone ?? '',
      username: a.user.username,
    });
    setRows(a.socials.map((s) => ({ platform: s.platform, username: s.username, count: { followers: s.following_count, verified: Boolean(s.verified_at) } })));
  }, [a]);

  if (q.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (q.isError || !a) return <div className="p-5"><Banner>{errorMessage(q.error)}</Banner></div>;

  const brand = a.user.account_type === 'brand';
  const field = (key: string, label: string, extra: Partial<Parameters<typeof TextField>[0]> = {}) => (
    <TextField label={label} value={form[key] ?? ''} onChange={(e) => setForm((f) => ({ ...f, [key]: e.target.value }))} error={fieldError(update.error, key)} {...extra} />
  );
  const done = { onSuccess: () => toast.show(t('account.saved')), onError: (e: unknown) => toast.show(errorMessage(e), 'error') };
  const saveDetails = () =>
    update.mutate(
      brand
        ? { business_name: form.business_name ?? '', contact_name: form.contact_name || null, contact_phone: form.contact_phone || null }
        : { name: form.name ?? '', known_as: form.known_as || null },
      done,
    );

  return (
    <div className="mx-auto max-w-3xl pb-10">
      <PageHeader
        title={t('account.title')}
        onBack={onBack}
        backLabel={onBack ? t('me.title') : undefined}
        actions={onViewProfile ? <Button size="bar" variant="secondary" onClick={() => onViewProfile(a.user.username)}>{t('account.viewProfile')}</Button> : undefined}
      />
      <div className="flex flex-col gap-8 px-4 md:px-8">
        <Section title={t('account.photo')} hint={t('account.photoHint')}>
          <div className="flex items-center gap-4">
            <Avatar name={a.user.name} src={a.user.image_url ?? undefined} size="lg" />
            <input
              ref={fileRef}
              type="file"
              accept="image/*"
              className="sr-only"
              aria-label={t('account.changePhoto')}
              onChange={(e) => {
                const f = e.target.files?.[0];
                if (f) photo.mutate(f, done);
                e.target.value = '';
              }}
            />
            <Button variant="secondary" disabled={photo.isPending} onClick={() => fileRef.current?.click()}>
              <Icon name="plus" size="sm" />
              {photo.isPending ? t('account.uploading') : t('account.changePhoto')}
            </Button>
          </div>
        </Section>

        <Section title={t('account.details')}>
          {brand ? (
            <>
              {field('business_name', t('account.businessName'))}
              {field('contact_name', t('account.contactName'), { icon: 'user' })}
              {field('contact_phone', t('account.contactPhone'), { icon: 'phone', type: 'tel', hint: t('account.phoneHint'), inputMode: 'tel' })}
            </>
          ) : (
            <>
              {field('name', t('account.name'), { icon: 'user', autoComplete: 'name' })}
              {field('known_as', t('account.knownAs'), { hint: t('account.knownAsHint') })}
            </>
          )}
          <Button onClick={saveDetails} disabled={update.isPending}>{t('account.save')}</Button>
        </Section>

        <Section title={t('account.username')}>
          {field('username', t('account.username'), { icon: 'at', autoCapitalize: 'none', hint: t('account.usernameHint', { username: form.username || a.user.username }) })}
          <Button onClick={() => update.mutate({ username: form.username ?? '' }, done)} disabled={update.isPending || form.username === a.user.username}>
            {t('account.save')}
          </Button>
        </Section>

        <Section title={t('account.email')}>
          <div className="flex items-center justify-between gap-4">
            <p className="min-w-0 truncate font-display">{a.user.email}</p>
            <Button variant="secondary" size="sm" onClick={() => setEmailOpen(true)}>{t('account.changeEmail')}</Button>
          </div>
        </Section>

        {!brand ? (
          <Section title={t('account.cities')} hint={t('account.citiesHint', { max: a.max_cities })}>
            <CitiesSection initial={a.cities} max={a.max_cities} />
          </Section>
        ) : null}

        {!brand ? (
          <Section title={t('account.niches')} hint={t('account.nichesHint', { max: a.max_niches })}>
            <NichesSection niches={a.niches} initial={a.niche_ids} max={a.max_niches} />
          </Section>
        ) : null}

        {!brand ? (
          <Section title={t('account.socials')} hint={t('account.socialsHint')}>
            {rows.map((r, i) => (
              <div key={i} className="flex flex-col gap-3 border-b border-border pb-4 last:border-0 last:pb-0">
                <div role="radiogroup" aria-label={t('account.platform')} className="tap flex gap-2 overflow-x-auto">
                  {a.platforms.filter((p) => p === r.platform || !rows.some((x) => x.platform === p)).map((p) => (
                    <button
                      key={p}
                      type="button"
                      role="radio"
                      aria-checked={r.platform === p}
                      onClick={() => setRows((xs) => xs.map((x, j) => (j === i ? { ...x, platform: p, count: undefined } : x)))}
                      className={`ch-caps flex shrink-0 items-center gap-1.5 rounded-pill px-3 py-1.5 text-2xs ring-1 outline-focus focus-visible:outline-2 ${r.platform === p ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface-raised text-fg ring-border'}`}
                    >
                      {isPlatform(p) ? <Icon name={p} size="sm" /> : null}
                      {platformName(p)}
                    </button>
                  ))}
                </div>
                <TextField label={t('account.handle')} icon="at" value={r.username} onChange={(e) => setRows((xs) => xs.map((x, j) => (j === i ? { ...x, username: e.target.value.replace(/^@/, ''), count: undefined } : x)))} />
                <p className="px-1 text-sm text-fg-muted">
                  {r.count?.verified
                    ? t('account.counted', { count: r.count.followers.toLocaleString('en-GB'), platform: platformName(r.platform) })
                    : t('account.notCounted', { platform: platformName(r.platform) })}
                </p>
                <button type="button" onClick={() => setRows((xs) => xs.filter((_, j) => j !== i))} className="self-start text-sm text-negative outline-focus focus-visible:outline-2">
                  {t('account.remove')}
                </button>
              </div>
            ))}
            <div className="flex flex-wrap gap-3">
              {rows.length < a.platforms.length ? (
                <Button
                  variant="secondary"
                  onClick={() => setRows((xs) => [...xs, { platform: a.platforms.find((p) => !xs.some((x) => x.platform === p)) ?? 'instagram', username: '' }])}
                >
                  <Icon name="plus" size="sm" />
                  {t('account.addSocial')}
                </Button>
              ) : null}
              <Button
                disabled={socials.isPending}
                onClick={() => socials.mutate(rows.map((r) => ({ platform: r.platform, username: r.username })), done)}
              >
                {t('account.save')}
              </Button>
            </div>
          </Section>
        ) : null}

        <Section title={t('account.danger')} hint={t('account.deleteHint')}>
          <button type="button" onClick={() => setDelOpen(true)} className="tap text-left font-display text-base text-negative outline-focus focus-visible:outline-2">
            {t('account.danger')}
          </button>
        </Section>
      </div>

      <Sheet open={emailOpen} onOpenChange={(o) => { setEmailOpen(o); if (!o) { setSent(null); setCode(''); } }} title={t('account.changeEmail')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          {sent ? (
            <>
              <Banner tone="accent">{t('account.codeSent', { email: sent })}</Banner>
              <TextField label={t('account.code')} inputMode="numeric" maxLength={4} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} error={fieldError(verifyEmail.error, 'code')} />
              <Button size="lg" disabled={code.length !== 4 || verifyEmail.isPending} onClick={() => verifyEmail.mutate(code, { onSuccess: () => { setEmailOpen(false); toast.show(t('account.saved')); } })}>
                {t('account.confirm')}
              </Button>
            </>
          ) : (
            <>
              <TextField label={t('account.newEmail')} icon="mail" type="email" value={newEmail} onChange={(e) => setNewEmail(e.target.value)} error={fieldError(requestEmail.error, 'email')} />
              <Button size="lg" disabled={!newEmail || requestEmail.isPending} onClick={() => requestEmail.mutate(newEmail, { onSuccess: (r) => setSent(r.pending_email) })}>
                {t('account.sendCode')}
              </Button>
            </>
          )}
        </div>
      </Sheet>

      <Sheet open={delOpen} onOpenChange={setDelOpen} title={t('account.danger')} description={t('account.deleteConfirm')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          <TextField label={t('account.password')} icon="lock" type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} error={fieldError(remove.error, 'password')} />
          <Button size="lg" disabled={!password || remove.isPending} onClick={() => remove.mutate(password, { onSuccess: onDeleted })}>
            {t('account.deleteNow')}
          </Button>
        </div>
      </Sheet>
    </div>
  );
}

/** The first validation message for one field, if the API returned one. */
function fieldError(error: unknown, key: string): string | undefined {
  const ctx = (error as { error?: { context?: { errors?: Record<string, string[]> } } } | null)?.error?.context?.errors;
  return ctx?.[key]?.[0];
}
