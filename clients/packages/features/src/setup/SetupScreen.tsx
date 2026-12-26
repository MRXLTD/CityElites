import { t, type MessageKey } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, ListRow, Skeleton, TextField } from '@collabhub/ui';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { CityPicker, type City } from '../account/CityPicker';
import { PhoneField } from '../account/PhoneField';
import { useAccount, useConfirmStep, useUpdateAccount, useUpdateCities, useUploadPhoto } from '../account/queries';
import { SocialsSection } from '../account/SocialsSection';
import { AuthHeading, AuthPage } from '../auth/AuthPage';
import { WriteToUs } from '../auth/WriteToUs';
import { errorMessage, fieldError } from '../errors';
import { LocationSearch } from '../house/LocationSearch';
import { useLocations } from '../house/queries';
import { PhotoPicker, type PhotoPickerHandle } from '../photo/PhotoPicker';
import { useLogout, useMe } from '../session';
import { LegalNote } from '../site/LegalNote';
import { OtherBrands } from '../team/BrandSheet';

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
 * opens the app.
 */
export function SetupScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const me = useMe();
  const account = useAccount();
  const logout = useLogout();
  const [writing, setWriting] = useState(false);
  const open = me.data?.setup ?? [];
  const step = open[0];
  const brand = me.data?.account_type === 'brand';
  const all: readonly string[] = me.data?.setup_steps ?? [];

  // Each step begins at its top (braces: scrollTo may hand back a promise, which is no clean-up).
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [step]);

  if (writing) return <AuthPage logo={false}><WriteToUs onClose={() => setWriting(false)} /></AuthPage>;

  const [title, body] = brand && step === 'photo' ? (['setup.logo', 'setup.logoBody'] as const) : (WORDS[step ?? 'photo'] ?? WORDS.photo!);
  const quiet = 'text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2';

  return (
    <AuthPage logo={false} long>
      <div key={step} className="ch-step-in flex flex-col gap-8 pt-6 md:pt-16">
        <div className="flex flex-col gap-4">
          <p className="ch-caps text-2xs text-accent">{open.length === 1 ? t('setup.last') : t('setup.step', { n: all.indexOf(step ?? '') + 1, total: all.length })}</p>
          <AuthHeading title={t(title)}>{t(body)}</AuthHeading>
        </div>
        {account.isError ? <Banner>{errorMessage(account.error)}</Banner> : null}
        {account.data && step ? <Step key={step} step={step} account={account.data} last={open.length === 1} /> : <Skeleton className="h-48 rounded-lg" />}
        <div className="flex gap-6">
          <button type="button" className={quiet} disabled={logout.isPending} onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}>{t('auth.logout')}</button>
          <button type="button" className={quiet} onClick={() => setWriting(true)}>{t('suspended.support')}</button>
          <OtherBrands className={quiet} />
        </div>
      </div>
    </AuthPage>
  );
}

function Step({ step, account, last }: { step: string; account: Account; last: boolean }) {
  switch (step) {
    case 'password': return <PasswordStep last={last} />;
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
function useNext(step: string, save?: () => Promise<unknown>, more?: { password: string; password_confirmation: string }) {
  const confirm = useConfirmStep();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const go = async () => {
    setBusy(true);
    setError(null);
    try {
      await save?.();
      await confirm.mutateAsync({ step, ...more });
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
function PasswordStep({ last }: { last: boolean }) {
  const me = useMe();
  const [password, setPassword] = useState('');
  const [again, setAgain] = useState('');
  const next = useNext('password', undefined, { password, password_confirmation: again });
  const mismatch = again !== '' && password !== again;
  return (
    <Next next={next} ready={password.length >= 8 && password === again} last={last} field="password">
      {/* Password managers save it for the right account. */}
      <input type="email" name="email" autoComplete="username" value={me.data?.email ?? ''} readOnly hidden />
      <TextField label={t('setup.passwordLabel')} icon="lock" type="password" autoComplete="new-password" required minLength={8} value={password} onChange={(e) => setPassword(e.target.value)} hint={t('setup.passwordHint')} error={fieldError(next.error, 'password')} />
      <TextField label={t('password.confirm')} icon="lock" type="password" autoComplete="new-password" required value={again} onChange={(e) => setAgain(e.target.value)} error={mismatch ? t('password.mismatch') : undefined} />
    </Next>
  );
}

function PhotoStep({ account, last }: { account: Account; last: boolean }) {
  const upload = useUploadPhoto();
  const picker = useRef<PhotoPickerHandle>(null);
  const next = useNext('photo');
  const user = account.user;
  const pick = () => picker.current?.open();
  return (
    <Next next={next} ready={!!user.image_url} last={last}>
      <div className="flex flex-col items-center gap-5 py-2">
        <button type="button" onClick={pick} aria-label={t(user.image_url ? 'setup.otherPhoto' : 'setup.choosePhoto')} className="tap rounded-round outline-focus focus-visible:outline-2">
          {user.image_url ? (
            <img src={user.image_url} alt="" className="size-40 rounded-round object-cover" />
          ) : (
            <span className="flex size-40 items-center justify-center rounded-round bg-surface text-accent ring-1 ring-inset ring-border-strong">
              <Icon name="plus" />
            </span>
          )}
        </button>
        <Button variant={user.image_url ? 'quiet' : 'secondary'} size="md" disabled={upload.isPending} onClick={pick}>
          {upload.isPending ? t('account.uploading') : t(user.image_url ? 'setup.otherPhoto' : 'setup.choosePhoto')}
        </Button>
        <PhotoPicker ref={picker} kind="profile" onPicked={(file, more) => upload.mutateAsync({ file, ...more })} />
      </div>
    </Next>
  );
}

function NameStep({ account, last }: { account: Account; last: boolean }) {
  const [name, setName] = useState(account.user.name);
  const [known, setKnown] = useState(account.known_as ?? '');
  const [cities, setCities] = useState<City[]>(account.cities);
  const update = useUpdateAccount();
  const saveCities = useUpdateCities();
  const next = useNext('name', async () => {
    await update.mutateAsync({ name: name.trim(), known_as: known.trim() || null });
    await saveCities.mutateAsync(cities.map((c) => c.id));
  });
  return (
    <Next next={next} ready={name.trim() !== '' && cities.length > 0} last={last} field="name known_as">
      <TextField label={t('account.name')} icon="user" autoComplete="name" required value={name} onChange={(e) => setName(e.target.value)} error={fieldError(next.error, 'name')} />
      <TextField label={t('account.knownAs')} hint={t('account.knownAsHint')} value={known} onChange={(e) => setKnown(e.target.value)} error={fieldError(next.error, 'known_as')} />
      <div className="flex flex-col gap-2">
        <span className="ch-caps px-1 text-2xs text-fg-muted">{t('account.cities')}</span>
        <CityPicker cities={cities} onChange={setCities} max={account.max_cities} />
      </div>
    </Next>
  );
}

function SocialsStep({ account, last }: { account: Account; last: boolean }) {
  const next = useNext('socials');
  return (
    <Next next={next} ready={account.socials.length > 0} last={last}>
      <SocialsSection quiet platforms={account.platforms} saved={account.socials} />
    </Next>
  );
}

function BirthdayStep({ account, last }: { account: Account; last: boolean }) {
  const [day, setDay] = useState(account.born_on ?? '');
  const update = useUpdateAccount();
  const next = useNext('birthday', () => update.mutateAsync({ born_on: day }));
  return (
    <Next next={next} ready={day !== ''} last={last} field="born_on">
      <TextField label={t('setup.birthdayLabel')} icon="calendar" type="date" autoComplete="bday" required min="1900-01-02" max={new Date().toISOString().slice(0, 10)} value={day} onChange={(e) => setDay(e.target.value)} error={fieldError(next.error, 'born_on')} />
    </Next>
  );
}

function PhoneStep({ account, last }: { account: Account; last: boolean }) {
  const [phone, setPhone] = useState(account.phone ?? '');
  const update = useUpdateAccount();
  const next = useNext('phone', () => update.mutateAsync({ phone }));
  return (
    <Next next={next} ready={phone !== ''} last={last} field="phone">
      <PhoneField label={t('setup.phoneLabel')} value={phone} onChange={setPhone} error={fieldError(next.error, 'phone')} />
    </Next>
  );
}

function LocationStep({ last }: { last: boolean }) {
  const list = useLocations();
  const next = useNext('location');
  const places = list.data?.data ?? [];
  return (
    <Next next={next} ready={places.length > 0} last={last}>
      {places.length > 0 ? (
        <Card tone="list" padding="none">
          {places.map((l) => <ListRow key={l.id} title={l.label} subtitle={l.address === l.label ? undefined : l.address} leading={<Icon name="pin" size="sm" className="text-accent" />} trailing={<Icon name="check" size="sm" className="text-accent" />} />)}
        </Card>
      ) : null}
      <LocationSearch quiet />
    </Next>
  );
}

function ContactStep({ account, last }: { account: Account; last: boolean }) {
  const [name, setName] = useState(account.contact_name ?? '');
  const [phone, setPhone] = useState(account.contact_phone ?? '');
  const update = useUpdateAccount();
  const next = useNext('contact', () => update.mutateAsync({ contact_name: name.trim(), contact_phone: phone }));
  return (
    <Next next={next} ready={name.trim() !== '' && phone !== ''} last={last} field="contact_name contact_phone">
      <TextField label={t('account.contactName')} icon="user" autoComplete="name" required value={name} onChange={(e) => setName(e.target.value)} error={fieldError(next.error, 'contact_name')} />
      <PhoneField label={t('account.contactPhone')} value={phone} onChange={setPhone} error={fieldError(next.error, 'contact_phone')} />
    </Next>
  );
}
