import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { DoorPage } from './auth/DoorPage';

/**
 * The server doesn't answer, or answers with an error (user decision
 * 2026-12-25): said once, instead of an empty Home. `useMe` asks again by
 * itself, less and less often.
 */
export function AwayScreen({ onAgain, busy }: { onAgain: () => void; busy: boolean }) {
  return (
    <div role="alert">
      <DoorPage title={t('away.title')} body={t('away.body')}>
        <Button size="lg" arrow={false} disabled={busy} onClick={onAgain}>{t(busy ? 'away.trying' : 'away.again')}</Button>
      </DoorPage>
    </div>
  );
}
