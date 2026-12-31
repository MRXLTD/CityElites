import { t } from '@collabhub/i18n';
import { Sheet } from '@collabhub/ui';
import { LoginForm } from './LoginScreen';

/** Logging in over the page they are on, blurred behind it (user decision 2026-12-31): they stay where they are. */
export function LoginSheet({ open, onOpenChange, onDone, onForgot, onAccess }: { open: boolean; onOpenChange: (open: boolean) => void; onDone: () => void; onForgot: () => void; onAccess: () => void }) {
  return (
    <Sheet glass bare open={open} onOpenChange={onOpenChange} title={t('site.login')} closeLabel={t('common.close')}>
      <div className="pt-6 pb-2 lg:px-3"><LoginForm small onDone={onDone} onForgot={onForgot} onAccess={onAccess} /></div>
    </Sheet>
  );
}
