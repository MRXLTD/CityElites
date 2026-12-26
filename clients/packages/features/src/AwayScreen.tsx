import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { AuthHeading, AuthPage } from './auth/AuthPage';

/**
 * The server doesn't answer, or answers with an error (user decision
 * 2026-12-25): said once, instead of an empty Home. `useMe` asks again by
 * itself, less and less often.
 */
export function AwayScreen({ onAgain, busy }: { onAgain: () => void; busy: boolean }) {
  return (
    <AuthPage logo={false}>
      <div role="alert" className="flex flex-col gap-8">
        <AuthHeading title={t('away.title')}>{t('away.body')}</AuthHeading>
        <Button size="lg" arrow={false} disabled={busy} onClick={onAgain}>{t(busy ? 'away.trying' : 'away.again')}</Button>
      </div>
    </AuthPage>
  );
}
