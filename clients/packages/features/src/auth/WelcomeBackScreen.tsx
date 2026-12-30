import { t } from '@collabhub/i18n';
import { Banner, Button, Film, LogoMark } from '@collabhub/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { DoorPage } from './DoorPage';

/** The login's film, the iPhone app's own (user decision 2026-12-30). */
const FILM = { src: '/gfx/video/welcome.mp4', poster: '/gfx/video/welcome.webp' };

/**
 * Between the login and the app, once: our team has approved them. An occasion of its own, never the
 * plain page of the other doors (user decision 2026-12-30): the film, full screen, and their name.
 * What is left of the first setup follows.
 */
export function WelcomeScreen() {
  const me = useMe().data;
  const go = useWelcomed();
  const left = (me?.setup.length ?? 0) > 0;
  const brand = me?.account_type === 'brand';
  const name = brand ? me.display_name : ((me?.name ?? '').split(' ')[0] ?? '');
  return (
    <main className="on-dark relative isolate flex min-h-dvh flex-col justify-end px-6 lg:justify-center pt-safe pb-safe md:px-12 lg:px-20">
      <Film {...FILM} />
      <div className="ch-step-in flex w-full max-w-xl flex-col gap-8 py-12 lg:py-20">
        <LogoMark className="h-10 w-auto self-start" />
        <div className="flex flex-col gap-4">
          <p className="ch-caps text-xs text-accent">{t('welcome.eyebrow')}</p>
          <h1 className="font-display ch-head text-6xl leading-none tracking-tight wrap-anywhere lg:text-8xl">{t('welcome.title', { name })}</h1>
          <p className="max-w-md text-lg text-fg">{t(brand ? (left ? 'welcome.brand' : 'welcome.brandDone') : left ? 'welcome.creator' : 'welcome.creatorDone')}</p>
        </div>
        {go.error ? <Banner>{errorMessage(go.error)}</Banner> : null}
        <Button size="lg" className="w-full max-w-md" disabled={go.isPending} onClick={() => go.mutate()}>{t(left ? 'welcome.setup' : 'welcome.action')}</Button>
      </div>
    </main>
  );
}

/** Between the login and the app, once: logging in ended their pause (user decision 2026-12-25). */
export function WelcomeBackScreen() {
  const me = useMe();
  const go = useWelcomed();
  return (
    <DoorPage title={t('welcomeBack.title')} body={t(me.data?.account_type === 'brand' ? 'welcomeBack.brand' : 'welcomeBack.creator')}>
      {go.error ? <Banner>{errorMessage(go.error)}</Banner> : null}
      <Button size="lg" arrow={false} disabled={go.isPending} onClick={() => go.mutate()}>{t('welcomeBack.action')}</Button>
    </DoorPage>
  );
}

/** The app opens where they were heading as soon as the account says they have been welcomed. */
function useWelcomed() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => unwrap(await api.POST('/me/welcomed')),
    onSuccess: (user) => qc.setQueryData(['me'], user),
  });
}
