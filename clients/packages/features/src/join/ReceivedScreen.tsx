import { t } from '@collabhub/i18n';
import { Button, EmptyState } from '@collabhub/ui';

export function ReceivedScreen({ onBack }: { onBack: () => void }) {
  return (
    <main className="bg-backdrop flex min-h-dvh items-center justify-center p-5">
      <EmptyState icon="check" title={t('join.receivedTitle')} body={t('join.receivedBody')} action={<Button variant="secondary" onClick={onBack}>{t('join.backToLogin')}</Button>} />
    </main>
  );
}
