import { t, type MessageKey } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, ListRow, QuietLink, TextField, SkeletonFields } from '@collabhub/ui';
import { DayField } from '../DateTimeFields';
import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { CityPicker, type City } from '../account/CityPicker';
import { PhoneField } from '../account/PhoneField';
import { PhotosSection } from '../account/PhotosSection';
import { useAccount, useConfirmStep, useUpdateAccount, useTakenContact, useTakenSocials, useUpdateCities, useUpdateSocials } from '../account/queries';
import { SocialFields, toHandles, toSocials } from '../account/SocialFields';
import { AuthHeading, AuthPage } from '../auth/AuthPage';
import { WriteToUs } from '../auth/WriteToUs';
import { errorMessage, fieldError } from '../errors';
import { AreaPicker, LocationSearch } from '../house/LocationSearch';
import { KindSwitch } from '../house/LocationsScreen';
import { useAddLocation, useLocations } from '../house/queries';
import { useLogout, useMe } from '../session';
import { LegalNote } from '../site/LegalNote';
import { OtherBrands } from '../team/BrandSheet';
import { UsernameField, useUsername } from './UsernameField';

type Account = NonNullable<ReturnType<typeof useAccount>['data']>;

/** The words of each step; which ones there are says the server (`setup_steps`, Domain\Membership\Setup). */
const WORDS: Record<string, [title: MessageKey, body: MessageKey]> = {
  password: ['setup.password', 'setup.passwordBody'],
  photo: ['setup.photo', 'setup.photoBody'],
  name: ['setup.name', 'setup.nameBody'],
  socials: ['setup.socials', 'setup.socialsBody'],
  birthday: ['setup.birthday', 'setup.birthdayBody'],
  phone: ['setup.phone', 'setup.phoneBody'],
  location: ['setup.location', 'setup.locationBody'],
  contact: ['setup.contact', 'setup.contactBody'],
};

/**
 * Between the login and the app: what a membership needs, one step at a time
 * and none to skip (user decision 2026-12-25). What the member told us when
 * they applied is filled in. Finishing the last step accepts the terms and
 * opens the app. A round button leads back a step, as far as the first (user
 * decision 2026-12-31); Continue goes on from there.
 */
export function SetupScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const me = useMe();
  const account = useAccount();
  const logout = useLogout();
  const [writing, setWriting] = useState(false);
  const open = me.data?.setup ?? [];
  const all: readonly string[] = me.data?.setup_steps ?? [];
  /** A step done already that they went back to. */
  const [looking, setLooking] = useState<string | null>(null);
  const step = looking ?? open[0];
  const at = all.indexOf(step ?? '');
  const last = looking === null && open.length === 1;
  const confirmed = (done: string) => {
    if (looking !== done) return;
    const following = all[at + 1];
    setLooking(following === undefined || following === open[0] ? null : following);
  };
  const brand = me.data?.account_type === 'brand';
  const told: readonly string[] = me.data?.setup_told ?? [];

  // Each step begins at its top (braces: scrollTo may hand back a promise, which is no clean-up).
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [step]);

  if (writing) return <AuthPage logo={false}><WriteToUs onClose={() => setWriting(false)} /></AuthPage>;

  const [title, body] = brand && step === 'photo' ? (account.data?.username_open ? (['setup.brand', 'setup.brandBody'] as const) : (['setup.logo', 'setup.logoBody'] as const))
    : step === 'name' && told.includes('name') && told.includes('city') ? (['setup.called', 'setup.calledBody'] as const)
      : step === 'contact' && told.includes('contact_name') ? (['setup.contact', 'setup.contactPhoneBody'] as const)
        : (WORDS[step ?? 'photo'] ?? WORDS.photo!);
  const quiet = 'text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2';

  return (
    <AuthPage logo={false} long corner={at > 0 ? (
      <button type="button" aria-label={t('setup.back')} onClick={() => setLooking(all[at - 1] ?? null)} className="glass tap flex size-11 items-center justify-center rounded-round text-fg outline-focus focus-visible:outline-2">
        <Icon name="back" size="lg" />
      </button>
    ) : null}>
      <div key={step} className="ch-step-in flex flex-col gap-8 pt-6 md:pt-16">
        <div className="flex flex-col gap-4">
          <p className="ch-caps text-2xs text-accent">{last ? t('setup.last') : t('setup.step', { n: at + 1, total: all.length })}</p>
          <AuthHeading title={t(title)}>{t(body)}</AuthHeading>
        </div>
        {account.isError ? <Banner>{errorMessage(account.error)}</Banner> : null}
        {account.data && step ? <Confirmed value={confirmed}><Step key={step} step={step} account={account.data} last={last} kept={looking === step} /></Confirmed> : <SkeletonFields />}
        <div className="flex flex-wrap items-center justify-center gap-x-6">
          <QuietLink disabled={logout.isPending} onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}>{t('auth.logout')}</QuietLink>
          <QuietLink onClick={() => setWriting(true)}>{t('suspended.support')}</QuietLink>
          <OtherBrands className={quiet} />
        </div>
      </div>
    </AuthPage>
  );
}

/** Told that a step is right: one they went back to leads on to the next. */
const Confirmed = createContext<(step: string) => void>(() => {});

function Step({ step, account, last, kept }: { step: string; account: Account; last: boolean; /** Done already. */ kept: boolean }) {
  switch (step) {
    case 'password': return <PasswordStep last={last} kept={kept} />;
    case 'photo': return <PhotoStep account={account} last={last} />;
    case 'name': return <NameStep account={account} last={last} />;
    case 'socials': return <SocialsStep account={account} last={last} />;
    case 'birthday': return <BirthdayStep account={account} last={last} />;
    case 'phone': return <PhoneStep account={account} last={last} />;
    case 'location': return <LocationStep last={last} />;
    case 'contact': return <ContactStep account={account} last={last} />;
    default: return null;
  }
}

/** Saves what a step asks for (if anything), confirms it, and says what is wrong. */
function useNext(step: string, save?: () => Promise<unknown>, more?: { password?: string; password_confirmation?: string }) {
  const confirm = useConfirmStep();
  const confirmed = useContext(Confirmed);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const go = async () => {
    setBusy(true);
    setError(null);
    try {
      await save?.();
      await confirm.mutateAsync({ step, ...more });
      confirmed(step);
    } catch (e) {
      setError(e);
    }
    setBusy(false);
  };
  return { go: () => void go(), busy, error };
}

function Next({ next, ready, last, field, children }: { next: ReturnType<typeof useNext>; ready: boolean; last: boolean; /** Its message stands at the field instead. */ field?: string; children: ReactNode }) {
  const general = next.error && !(field && field.split(' ').some((f) => fieldError(next.error, f)));
  return (
    <form
      className="flex flex-col gap-6"
      onSubmit={(e) => {
        e.preventDefault();
        if (ready && !next.busy) next.go();
      }}
    >
      {children}
      {general ? <Banner>{errorMessage(next.error)}</Banner> : null}
      {last ? <LegalNote text="setup.agree" /> : null}
      <Button type="submit" size="lg" disabled={!ready || next.busy}>{t(last ? 'setup.finish' : 'common.continue')}</Button>
    </form>
  );
}

/** Optional at every login after this one: a code by email always works too (user decision 2026-12-26). */
function PasswordStep({ last, kept }: { last: boolean; kept: boolean }) {
  const me = useMe();
  const [password, setPassword] = useState('');
  const [again, setAgain] = useState('');
  /** They came back and leave it as it is. */
  const same = kept && password === '' && again === '';
  const next = useNext('password', undefined, same ? {} : { password, password_confirmation: again });
  const mismatch = again !== '' && password !== again;
  return (
    <Next next={next} ready={same || (password.length >= 8 && password === again)} last={last} field="password">
      {/* Password managers save it for the right account. */}
      <input type="email" name="email" autoComplete="username" value={me.data?.email ?? ''} readOnly hidden />
      <TextField label={t('setup.passwordLabel')} icon="lock" type="password" autoComplete="new-password" required={!same} minLength={8} value={password} onChange={(e) => setPassword(e.target.value)} hint={t(kept ? 'setup.passwordKept' : 'setup.passwordHint')} error={fieldError(next.error, 'password')} />
      <TextField label={t('password.confirm')} icon="lock" type="password" autoComplete="new-password" required={!same} value={again} onChange={(e) => setAgain(e.target.value)} error={mismatch ? t('password.mismatch') : undefined} />
    </Next>
  );
}

/** At least one photo, up to five (user decision 2026-12-26): the card of Your profile. A brand chooses its username here too. */
function PhotoStep({ account, last }: { account: Account; last: boolean }) {
  const username = useUsername(account);
  const update = useUpdateAccount();
  const brand = account.user.account_type === 'brand';
  const next = useNext('photo', async () => {
    if (brand && 'username' in username.changes) await update.mutateAsync(username.changes);
  });
  return (
    <Next next={next} ready={account.photos.length > 0 && (!brand || username.ready)} last={last} field="username">
      <PhotosSection first account={account} />
      {brand ? <UsernameField choice={username} error={fieldError(next.error, 'username')} /> : null}
    </Next>
  );
}

/** What they said when they asked to join is not asked again (user decision 2026-12-31). */
const useTold = (field: string) => ((useMe().data?.setup_told ?? []) as readonly string[]).includes(field);

function NameStep({ account, last }: { account: Account; last: boolean }) {
  const named = useTold('name');
  const placed = useTold('city');
  const [name, setName] = useState(account.user.name);
  const [known, setKnown] = useState(account.known_as ?? '');
  const [city, setCity] = useState<City | null>(account.cities[0] ?? null);
  const update = useUpdateAccount();
  const saveCities = useUpdateCities();
  const username = useUsername(account);
  const next = useNext('name', async () => {
    await update.mutateAsync({ ...(named ? {} : { name: name.trim() }), known_as: known.trim() || null, ...username.changes });
    if (city && !placed) await saveCities.mutateAsync([city.id]);
  });
  return (
    <Next next={next} ready={name.trim() !== '' && city !== null && username.ready} last={last} field="name known_as username">
      {named ? null : <TextField label={t('account.name')} placeholder={t('account.namePlaceholder')} icon="user" autoComplete="name" required value={name} onChange={(e) => setName(e.target.value)} error={fieldError(next.error, 'name')} />}
      <TextField label={t('account.knownAs')} placeholder={t('account.knownAsPlaceholder')} hint={t('account.knownAsHint')} value={known} onChange={(e) => setKnown(e.target.value)} error={fieldError(next.error, 'known_as')} />
      <UsernameField choice={username} error={fieldError(next.error, 'username')} />
      {placed ? null : <CityPicker city={city} onChange={setCity} />}
    </Next>
  );
}

function SocialsStep({ account, last }: { account: Account; last: boolean }) {
  const [handles, setHandles] = useState(() => toHandles(account.platforms, account.socials));
  const save = useUpdateSocials();
  const socials = toSocials(account.platforms, handles);
  const taken = useTakenSocials(socials);
  const next = useNext('socials', () => save.mutateAsync(socials));
  return (
    <Next next={next} ready={socials.length > 0 && taken.ready} last={last}>
      <SocialFields platforms={account.platforms} handles={handles} problems={taken.problems} onChange={setHandles} />
    </Next>
  );
}

function BirthdayStep({ account, last }: { account: Account; last: boolean }) {
  const [day, setDay] = useState(account.born_on ?? '');
  const update = useUpdateAccount();
  const next = useNext('birthday', () => update.mutateAsync({ born_on: day }));
  return (
    <Next next={next} ready={day !== ''} last={last} field="born_on">
      <DayField label={t('setup.birthdayLabel')} autoComplete="bday" required min="1900-01-02" max={new Date().toISOString().slice(0, 10)} value={day} onChange={setDay} error={fieldError(next.error, 'born_on')} />
    </Next>
  );
}

function PhoneStep({ account, last }: { account: Account; last: boolean }) {
  const [phone, setPhone] = useState(account.phone ?? '');
  const update = useUpdateAccount();
  const taken = useTakenContact('phone', phone);
  const next = useNext('phone', () => update.mutateAsync({ phone }));
  return (
    <Next next={next} ready={phone !== '' && taken.ready} last={last} field="phone">
      <PhoneField label={t('setup.phoneLabel')} value={phone} onChange={setPhone} error={taken.problem ?? fieldError(next.error, 'phone')} />
    </Next>
  );
}

function LocationStep({ last }: { last: boolean }) {
  const list = useLocations();
  const next = useNext('location');
  const places = list.data?.data ?? [];
  const add = useAddLocation();
  const [picked, setPicked] = useState<'place' | 'remote' | null>(null);
  const kind = picked ?? (list.data?.remote ? 'remote' : 'place');
  return (
    <Next next={next} ready={places.length > 0} last={last}>
      <KindSwitch value={kind} onChange={setPicked} />
      <p className="px-1 text-sm text-fg-muted">{t(kind === 'remote' ? 'locations.remoteHint' : 'locations.placeHint')}</p>
      {places.length > 0 ? (
        <Card tone="list" padding="none">
          {places.map((l) => <ListRow key={l.id} title={l.label} subtitle={l.remote ? t('locations.around', { km: l.radius_km ?? 0 }) : l.address === l.label ? undefined : l.address} leading={<Icon name="pin" size="sm" className="text-accent" />} trailing={<Icon name="check" size="sm" className="text-accent" />} />)}
        </Card>
      ) : null}
      {kind === 'remote' ? <AreaPicker radius={list.data?.radius ?? []} action={t('locations.addCity')} busy={add.isPending} onPick={(p) => add.mutate(p)} /> : <LocationSearch quiet />}
      {add.isError ? <Banner>{errorMessage(add.error)}</Banner> : null}
    </Next>
  );
}

function ContactStep({ account, last }: { account: Account; last: boolean }) {
  const named = useTold('contact_name');
  const [name, setName] = useState(account.contact_name ?? '');
  const [phone, setPhone] = useState(account.contact_phone ?? '');
  const update = useUpdateAccount();
  const taken = useTakenContact('phone', phone);
  const next = useNext('contact', () => update.mutateAsync({ contact_name: name.trim(), contact_phone: phone }));
  return (
    <Next next={next} ready={name.trim() !== '' && phone !== '' && taken.ready} last={last} field="contact_name contact_phone">
      {named ? null : <TextField label={t('account.contactName')} icon="user" autoComplete="name" required value={name} onChange={(e) => setName(e.target.value)} error={fieldError(next.error, 'contact_name')} />}
      <PhoneField label={t('account.contactPhone')} value={phone} onChange={setPhone} error={taken.problem ?? fieldError(next.error, 'contact_phone')} />
    </Next>
  );
}
