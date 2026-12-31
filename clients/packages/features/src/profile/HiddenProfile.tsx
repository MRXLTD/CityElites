import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { ApiFailure } from '../api';
import { AuthHeading } from '../auth/AuthPage';

/** Why a profile, or what stands on it, cannot be shown; null: something else went wrong. */
export function whyHidden(error: unknown): 'private' | 'unavailable' | 'nobody' | null {
  if (!(error instanceof ApiFailure)) return null;
  if (error.error.code === 'profile_private') return 'private';
  if (error.error.code === 'profile_unavailable') return 'unavailable';
  return error.status === 404 ? 'nobody' : null;
}

/**
 * What a visitor finds in place of a profile (user decisions 2026-12-31). A private one, and one
 * that is currently not available (never why): what a profile looks like, dim and very blurry,
 * with a notice over it. The picture is always the same one: nothing of the member is on the page.
 * Nobody at all is a plain 404.
 */
export function HiddenProfile({ why, onHome, onLogin, onAccess }: { why: 'private' | 'unavailable' | 'nobody'; onHome: () => void; /** Visitors only. */ onLogin?: () => void; onAccess?: () => void }) {
  if (why === 'nobody') {
    return (
      <div className="flex min-h-dvh flex-col justify-center px-5 pt-safe pb-32 md:px-8">
        <div className="mx-auto flex w-full max-w-md flex-col gap-8">
          <div className="flex flex-col gap-4">
            <p className="ch-caps text-xs text-accent">{t('notFound.eyebrow')}</p>
            <AuthHeading title={t('notFound.title')}>{t('notFound.body')}</AuthHeading>
          </div>
          <Button size="lg" onClick={onHome}>{t('notFound.home')}</Button>
        </div>
      </div>
    );
  }
  const locked = why === 'private';
  return (
    <div className="relative flex min-h-dvh items-center justify-center overflow-hidden px-5 pt-safe pb-32 md:px-8 md:pb-10">
      <Anybody />
      <section aria-labelledby="hidden-profile" className="glass relative flex w-full max-w-md flex-col gap-6 rounded-xl p-6 text-center shadow-lg ring-1 ring-border md:p-8">
        <div className="flex flex-col gap-2">
          <h1 id="hidden-profile" className="font-display text-2xl ch-head tracking-tight text-balance">{t(locked ? 'profile.privateTitle' : 'profile.unavailableTitle')}</h1>
          {locked ? <p className="text-fg-muted">{t('profile.privateBody')}</p> : null}
        </div>
        <div className="flex flex-col gap-3">
          {locked && onLogin ? <Button size="lg" onClick={onLogin}>{t('site.login')}</Button> : <Button size="lg" onClick={onHome}>{t('notFound.home')}</Button>}
          {locked && onAccess ? <Button size="lg" variant="quiet" onClick={onAccess}>{t('auth.requestAccess')}</Button> : null}
        </div>
      </section>
    </div>
  );
}

/** The shape of a profile: a photo, a name, numbers, cards. Nobody's in particular. */
function Anybody() {
  const photo = '/gfx/images/site/face-4.webp';
  const bar = 'rounded-pill bg-fg';
  return (
    <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden opacity-40 select-none">
      <div className="ch-hidden-profile mx-auto flex h-full max-w-6xl flex-col gap-8 md:px-8 md:pt-12">
        <div className="flex flex-col gap-6 md:flex-row md:gap-10">
          <img src={photo} alt="" className="aspect-square w-full object-cover md:w-72 md:rounded-xl" />
          <div className="flex flex-1 flex-col gap-5 px-5 md:justify-center md:px-0">
            <span className="h-7 w-28 rounded-pill bg-action" />
            <span className={`h-12 w-3/5 ${bar}`} />
            <span className={`h-4 w-2/5 opacity-60 ${bar}`} />
            <div className="flex gap-10">{[0, 1, 2].map((n) => <span key={n} className={`h-10 w-20 opacity-80 ${bar}`} />)}</div>
          </div>
        </div>
        <div className="grid grid-cols-2 gap-4 px-5 md:grid-cols-3 md:px-0">
          {['hero-dining', 'reward-experience', 'hero-bar'].map((name) => <img key={name} src={`/gfx/images/site/${name}.webp`} alt="" className="aspect-square w-full rounded-lg object-cover" />)}
        </div>
      </div>
    </div>
  );
}
