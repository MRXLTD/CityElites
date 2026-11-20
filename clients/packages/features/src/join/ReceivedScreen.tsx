import { t } from '@collabhub/i18n';
import { Button, EmptyState } from '@collabhub/ui';
import { AuthPage } from '../auth/AuthPage';

export function ReceivedScreen({ onBack }: { onBack: () => void }) {
  return (
    <AuthPage>
      <EmptyState icon="check" title={t('join.receivedTitle')} body={t('join.receivedBody')} action={<Button variant="secondary" onClick={onBack}>{t('join.backToLogin')}</Button>} />
    </AuthPage>
  );
}
