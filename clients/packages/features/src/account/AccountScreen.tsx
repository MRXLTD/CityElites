import { t } from '@collabhub/i18n';
import { Banner, Button, Column, Columns, Icon, PageHeader, QuietLink, Sheet, TextField, useToast, SkeletonForm, SkeletonFields } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage, fieldError } from '../errors';
import { SwitchCard } from '../house/editor/parts';
import { Block } from './Block';
import { CityPicker } from './CityPicker';
import { LanguagePicker } from './LanguagePicker';
import { NichePicker } from './NichePicker';
import { PhoneField } from './PhoneField';
import { SocialFields, toHandles, toSocials } from './SocialFields';
import { useAbout, useSaveAbout, type About } from './aboutQueries';
import { CountedText } from './CountedText';
import { PhotosSection } from './PhotosSection';
import { useAccount, useRequestEmail, useUpdateAccount, useUpdateCities, useUpdateLanguages, useUpdateNiches, useTakenContact, useTakenSocials, useUpdateSocials, useVerifyEmail } from './queries';
import { useBlink } from './useBlink';
import { useBlock } from './useBlock';

type Account = NonNullable<ReturnType<typeof useAccount>['data']>;

/**
 * Your profile: photos, an intro line, the way to the About page, details,
 * email, city, languages, niches, social media profiles, and a quiet way to
 * leave. Every block has a Save of its own, which appears once something in it
 * has changed (user decision 2026-12-30); a new email address asks for a code.
 */
export function AccountScreen({ onBack, onLeave, onAbout, onViewProfile }: { onBack?: () => void; onAbout: () => void; onLeave?: () => void; onViewProfile?: (username: string) => void }) {
  const q = useAccount();
  const about = useAbout();
  const a = q.data;
  useBlink(!!a && !!about.data);
  if (q.isPending) return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('account.eyebrow')} title={t('account.title')} onBack={onBack} backLabel={t('common.back')} />
      <div className="px-5 md:px-8"><SkeletonForm left={[1, 1, 3]} right={[1, 1, 4]} /></div>
    </div>
  );
  if (q.isError || !a) return <div className="p-5"><Banner>{errorMessage(q.error)}</Banner></div>;
  const brand = a.user.account_type === 'brand';
  // Of a brand's staff only what is about the person is theirs (user decision 2026-12-30).
  const staff = a.user.access === 'staff';

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader
        eyebrow={t('account.eyebrow')}
        title={t('account.title')}
        onBack={onBack} backLabel={t('common.back')}
        actions={onViewProfile ? <Button size="bar" variant="secondary" onClick={() => onViewProfile(a.user.username)}>{t('account.viewProfile')}</Button> : undefined}
      />
      {staff ? (
        <div className="flex max-w-2xl flex-col gap-4 px-5 md:px-8">
          <Email account={a} />
          <p className="text-sm text-fg-muted">{t('team.staffProfile', { brand: a.user.display_name })}</p>
        </div>
      ) : (
      <Columns className="px-5 md:px-8">
        <Column>
        <PhotosSection account={a} />
        {about.data ? <Intro about={about.data} onAbout={onAbout} /> : <SkeletonFields fields={1} />}
        <Details account={a} />
        <Email account={a} />
        <PublicProfile account={a} />
        </Column>
        <Column>
        {brand ? null : <CityBlock account={a} />}
        {brand ? null : <Languages account={a} />}
        <Niches account={a} />
        <Socials account={a} />
        </Column>
      </Columns>
      )}
      <div className="mt-8 flex flex-col px-5 md:px-8">
        {/* Small and quiet (user decision 2026-12-18): leads to Pause or Cancel my card. */}
        {onLeave ? <QuietLink onClick={onLeave}>{t(a.user.main ? 'me.leaveRow' : 'team.leaveRow')}</QuietLink> : null}
      </div>
    </div>
  );
}

/** Whether visitors who aren't logged in see it (user decision 2026-12-31); a switch saves at once. */
function PublicProfile({ account: a }: { account: Account }) {
  const save = useUpdateAccount();
  const toast = useToast();
  return (
    <SwitchCard
      id="public-profile"
      title={t('account.public')}
      hint={t('account.publicHint')}
      checked={save.isPending ? !!save.variables?.guests_see_profile : a.guests_see_profile}
      onChange={(on) => save.mutate({ guests_see_profile: on }, { onSuccess: () => toast.show(t('settings.saved')), onError: (e) => toast.show(errorMessage(e), 'error') })}
    />
  );
}

function Intro({ about, onAbout }: { about: About; onAbout: () => void }) {
  const save = useSaveAbout();
  const block = useBlock({ intro: about.intro ?? '' }, ({ intro }) => save.mutateAsync({ intro: intro.trim() || null }));
  return (
    <Block name="intro" title={t('profile.about')} block={block}>
      <CountedText oneLine label={t('about.intro')} hint={t('about.introHint')} value={block.draft.intro} onChange={(intro) => block.set({ intro })} max={about.max_intro} rows={2} />
      <Button variant="secondary" className="self-start" onClick={onAbout}><Icon name="pencil" size="sm" />{t('about.edit')}</Button>
    </Block>
  );
}

function Details({ account: a }: { account: Account }) {
  const update = useUpdateAccount();
  const brand = a.user.account_type === 'brand';
  const saved: Record<string, string> = brand
    ? { business_name: a.business_name ?? '', contact_name: a.contact_name ?? '', contact_phone: a.contact_phone ?? '' }
    : { name: a.user.name, known_as: a.known_as ?? '', phone: a.phone ?? '' };
  const block = useBlock(saved, (d) => update.mutateAsync(Object.fromEntries(Object.entries(d).filter(([k, v]) => v !== saved[k]).map(([k, v]) => [k, v.trim() || null]))));
  const field = (name: string) => ({ value: block.draft[name] ?? '', error: fieldError(block.error, name) });
  const text = (name: string) => ({ ...field(name), onChange: (e: { target: { value: string } }) => block.set({ [name]: e.target.value }) });
  const phone = (name: string) => ({ ...field(name), onChange: (v: string) => block.set({ [name]: v }) });
  const number = brand ? 'contact_phone' : 'phone';
  const taken = useTakenContact('phone', block.draft[number] ?? '', saved[number]);
  const names = Object.keys(saved);
  return (
    <Block name="details" title={t('account.details')} block={block} ready={taken.ready && names.every((n) => n === 'known_as' || (block.draft[n] ?? '').trim() !== '')} shown={names.some((n) => fieldError(block.error, n))}>
      {brand ? (
        <>
          <TextField label={t('account.businessName')} {...text('business_name')} />
          <TextField label={t(a.own_name === null ? 'account.contactName' : 'account.contactNameTeam')} icon="user" autoComplete="name" {...text('contact_name')} />
          <PhoneField label={t('account.contactPhone')} {...phone('contact_phone')} error={taken.problem ?? fieldError(block.error, 'contact_phone')} />
        </>
      ) : (
        <>
          <TextField label={t('account.name')} placeholder={t('account.namePlaceholder')} icon="user" autoComplete="name" {...text('name')} />
          <TextField label={t('account.knownAs')} placeholder={t('account.knownAsPlaceholder')} hint={t('account.knownAsHint')} {...text('known_as')} />
          <PhoneField label={t('account.phone')} hint={t('account.phoneHint')} {...phone('phone')} error={taken.problem ?? fieldError(block.error, 'phone')} />
        </>
      )}
    </Block>
  );
}

function Email({ account: a }: { account: Account }) {
  const update = useUpdateAccount();
  const toast = useToast();
  const requestEmail = useRequestEmail();
  const verifyEmail = useVerifyEmail();
  const [open, setOpen] = useState(false);
  const [newEmail, setNewEmail] = useState('');
  const taken = useTakenContact('email', open ? newEmail : '');
  const [code, setCode] = useState('');
  const [sent, setSent] = useState<string | null>(null);
  const block = useBlock({ own_name: a.own_name ?? '' }, (d) => update.mutateAsync({ own_name: d.own_name.trim() }));
  const close = (on: boolean) => {
    setOpen(on);
    if (!on) { setSent(null); setCode(''); }
  };
  return (
    <>
      <Block title={t(a.own_name === null ? 'account.email' : 'account.you')} block={a.own_name === null ? undefined : block} ready={block.draft.own_name.trim() !== ''} shown={!!fieldError(block.error, 'own_name')}>
        <div className="flex items-center justify-between gap-4">
          <p className="min-w-0 truncate font-display">{a.user.email}</p>
          <Button variant="secondary" size="sm" onClick={() => setOpen(true)}>{t('account.changeEmail')}</Button>
        </div>
        {/* Somebody of the brand's team has a name of their own. */}
        {a.own_name === null ? null : (
          <TextField label={t('account.ownName')} placeholder={t('account.namePlaceholder')} icon="user" autoComplete="name" hint={t('account.ownNameHint')} value={block.draft.own_name} onChange={(e) => block.set({ own_name: e.target.value })} error={fieldError(block.error, 'own_name')} />
        )}
      </Block>
      <Sheet open={open} onOpenChange={close} title={t('account.changeEmail')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          {sent ? (
            <>
              <Banner tone="notice">{t('account.codeSent', { email: sent })}</Banner>
              <TextField label={t('account.code')} inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} error={fieldError(verifyEmail.error, 'code')} />
              <Button size="lg" disabled={code.length !== 6 || verifyEmail.isPending} onClick={() => verifyEmail.mutate(code, { onSuccess: () => { close(false); toast.show(t('account.saved')); } })}>
                {t('account.confirm')}
              </Button>
            </>
          ) : (
            <>
              <TextField label={t('account.newEmail')} icon="mail" type="email" value={newEmail} onChange={(e) => setNewEmail(e.target.value)} error={taken.problem ?? fieldError(requestEmail.error, 'email')} />
              <Button size="lg" disabled={!newEmail || !taken.ready || requestEmail.isPending} onClick={() => requestEmail.mutate(newEmail, { onSuccess: (r) => setSent(r.pending_email) })}>
                {t('account.sendCode')}
              </Button>
            </>
          )}
        </div>
      </Sheet>
    </>
  );
}

function CityBlock({ account: a }: { account: Account }) {
  const save = useUpdateCities();
  const block = useBlock({ city: a.cities[0] ?? null }, ({ city }) => save.mutateAsync(city ? [city.id] : []));
  return (
    <Block name="city" title={t('account.city')} hint={t('account.cityHint')} block={block}>
      <CityPicker hideLabel city={block.draft.city} onChange={(city) => block.set({ city })} />
    </Block>
  );
}

function Languages({ account: a }: { account: Account }) {
  const save = useUpdateLanguages();
  const block = useBlock({ codes: a.language_codes }, ({ codes }) => save.mutateAsync(codes));
  return (
    <Block name="languages" title={t('account.languages')} hint={t('account.languagesHint', { max: a.max_languages })} block={block} ready={block.draft.codes.length > 0}>
      <LanguagePicker languages={a.languages} chosen={block.draft.codes} max={a.max_languages} onChange={(codes) => block.set({ codes })} />
    </Block>
  );
}

function Niches({ account: a }: { account: Account }) {
  const save = useUpdateNiches();
  const brand = a.user.account_type === 'brand';
  const block = useBlock({ ids: a.niche_ids }, ({ ids }) => save.mutateAsync(ids));
  return (
    <Block name="niches" title={t('account.niches')} hint={t(brand ? 'account.nichesHintBrand' : 'account.nichesHint', { max: a.max_niches })} block={block} ready={brand || block.draft.ids.length > 0}>
      <NichePicker niches={a.niches} chosen={block.draft.ids} max={a.max_niches} onChange={(ids) => block.set({ ids })} />
    </Block>
  );
}

function Socials({ account: a }: { account: Account }) {
  const save = useUpdateSocials();
  const brand = a.user.account_type === 'brand';
  const block = useBlock({ handles: toHandles(a.platforms, a.socials) }, ({ handles }) => save.mutateAsync(toSocials(a.platforms, handles)));
  const taken = useTakenSocials(toSocials(a.platforms, block.draft.handles));
  return (
    <Block name="socials" title={t('account.socials')} hint={t(brand ? 'account.socialsHintBrand' : 'account.socialsHint')} block={block} ready={taken.ready}>
      <SocialFields platforms={a.platforms} handles={block.draft.handles} problems={taken.problems} onChange={(handles) => block.set({ handles })} />
    </Block>
  );
}
