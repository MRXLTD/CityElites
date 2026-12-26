import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Icon, PageHeader, Sheet, Skeleton, TextField, useToast } from '@collabhub/ui';
import { useRef, useState, type ReactNode } from 'react';
import { errorMessage, fieldError } from '../errors';
import { CitiesSection } from './CitiesSection';
import { NichesSection } from './NichesSection';
import { ProofCard } from './ProofCard';
import { SavedField } from './SavedField';
import { SocialsSection } from './SocialsSection';
import { PhotoPicker, type PhotoPickerHandle } from '../photo/PhotoPicker';
import { useAccount, useRequestEmail, useUploadPhoto, useVerifyEmail } from './queries';

function Section({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-2">
      <h2 className="ch-caps px-4 text-2xs text-fg-muted">{title}</h2>
      <Card className="flex flex-col gap-4">{children}</Card>
      {hint ? <p className="px-4 text-xs text-fg-muted">{hint}</p> : null}
    </section>
  );
}

/**
 * Your profile: photo, details, email, cities, socials, and a quiet way to
 * leave. Everything saves by itself (user decision 2026-12-25); only a new
 * email address asks for a code.
 */
export function AccountScreen({ onBack, onLeave, onViewProfile }: { onBack?: () => void; onLeave?: () => void; onViewProfile?: (username: string) => void }) {
  const q = useAccount();
  const toast = useToast();
  const photo = useUploadPhoto();
  const requestEmail = useRequestEmail();
  const verifyEmail = useVerifyEmail();
  const picker = useRef<PhotoPickerHandle>(null);
  const [emailOpen, setEmailOpen] = useState(false);
  const [newEmail, setNewEmail] = useState('');
  const [code, setCode] = useState('');
  const [sent, setSent] = useState<string | null>(null);

  const a = q.data;
  if (q.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (q.isError || !a) return <div className="p-5"><Banner>{errorMessage(q.error)}</Banner></div>;

  const brand = a.user.account_type === 'brand';

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader
        eyebrow={t('account.eyebrow')}
        title={t('account.title')}
        onBack={onBack}
        backLabel={onBack ? t('nav.settings') : undefined}
        actions={onViewProfile ? <Button size="bar" variant="secondary" onClick={() => onViewProfile(a.user.username)}>{t('account.viewProfile')}</Button> : undefined}
      />
      <div className="flex flex-col gap-8 px-5 md:px-8">
        <Section title={t('account.photo')} hint={t('account.photoHint')}>
          <div className="flex items-center gap-4">
            <Avatar name={a.user.display_name} src={a.user.image_url ?? undefined} size="lg" elite={a.user.elite} />
            <PhotoPicker ref={picker} kind="profile" onPicked={(file) => photo.mutateAsync(file).then(() => toast.show(t('account.saved')))} />
            <Button variant="secondary" disabled={photo.isPending} onClick={() => picker.current?.open()}>
              <Icon name="plus" size="sm" />
              {photo.isPending ? t('account.uploading') : t('account.changePhoto')}
            </Button>
          </div>
        </Section>

        <Section title={t('account.details')}>
          {brand ? (
            <>
              <SavedField name="business_name" label={t('account.businessName')} value={a.business_name ?? ''} required />
              <SavedField name="contact_name" label={t('account.contactName')} value={a.contact_name ?? ''} icon="user" required />
              <SavedField name="contact_phone" label={t('account.contactPhone')} value={a.contact_phone ?? ''} phone required />
            </>
          ) : (
            <>
              <SavedField name="name" label={t('account.name')} value={a.user.name} icon="user" autoComplete="name" required />
              <SavedField name="known_as" label={t('account.knownAs')} value={a.known_as ?? ''} hint={t('account.knownAsHint')} />
              <SavedField name="phone" label={t('account.phone')} value={a.phone ?? ''} hint={t('account.phoneHint')} phone required />
            </>
          )}
        </Section>

        <Section title={t(a.own_name === null ? 'account.email' : 'account.you')}>
          <div className="flex items-center justify-between gap-4">
            <p className="min-w-0 truncate font-display">{a.user.email}</p>
            <Button variant="secondary" size="sm" onClick={() => setEmailOpen(true)}>{t('account.changeEmail')}</Button>
          </div>
          {/* Somebody of the brand's team has a name of their own. */}
          {a.own_name === null ? null : (
            <SavedField name="own_name" label={t('account.ownName')} value={a.own_name} icon="user" autoComplete="name" hint={t('account.ownNameHint')} required />
          )}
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
            <SocialsSection platforms={a.platforms} saved={a.socials} />
            {a.socials.some((s) => !s.proven) && a.proof_code ? <ProofCard more code={a.proof_code} socials={a.socials} /> : null}
          </Section>
        ) : null}

        {/* Small and quiet (user decision 2026-12-18): leads to Pause or Cancel my card. */}
        {onLeave ? (
          <button type="button" onClick={onLeave} className="tap self-center py-2 text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
            {t(a.user.main ? 'me.leaveRow' : 'team.leaveRow')}
          </button>
        ) : null}
      </div>

      <Sheet open={emailOpen} onOpenChange={(o) => { setEmailOpen(o); if (!o) { setSent(null); setCode(''); } }} title={t('account.changeEmail')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          {sent ? (
            <>
              <Banner tone="accent">{t('account.codeSent', { email: sent })}</Banner>
              <TextField label={t('account.code')} inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} error={fieldError(verifyEmail.error, 'code')} />
              <Button size="lg" disabled={code.length !== 6 || verifyEmail.isPending} onClick={() => verifyEmail.mutate(code, { onSuccess: () => { setEmailOpen(false); toast.show(t('account.saved')); } })}>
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

    </div>
  );
}

