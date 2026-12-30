import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { AuthHeading, AuthPage } from '../auth/AuthPage';

/** From the login: a card to activate, or the way to become a member (user decision 2026-12-30, picture 7). */
export function RequestAccessScreen({ onActivate, onCreator, onBrand, onLogin }: { onActivate: () => void; onCreator: () => void; onBrand: () => void; onLogin: () => void }) {
  return (
    <AuthPage>
      <div className="ch-step-in flex flex-col gap-8">
        <AuthHeading title={t('access.title')} />
        <section className="flex flex-col gap-4">
          <div>
            <h2 className="font-display text-xl">{t('access.emailTitle')}</h2>
            <p className="mt-1 text-fg-muted">{t('access.emailBody')}</p>
          </div>
          <Button size="lg" onClick={onActivate}>{t('auth.activateCard')}</Button>
        </section>
        <section className="flex flex-col gap-4 border-t border-border pt-8">
          <div>
            <h2 className="font-display text-xl">{t('access.memberTitle')}</h2>
            <p className="mt-1 text-fg-muted">{t('access.memberBody')}</p>
          </div>
          <div className="flex flex-col gap-3">
            <Button size="lg" variant="secondary" arrow={false} onClick={onCreator}>{t('access.creator')}</Button>
            <Button size="lg" variant="secondary" arrow={false} onClick={onBrand}>{t('access.brand')}</Button>
          </div>
        </section>
        <p className="text-sm text-fg-muted">
          {t('join.haveAccount')}{' '}
          <button type="button" onClick={onLogin} className="text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">{t('join.login')}</button>
        </p>
      </div>
    </AuthPage>
  );
}
