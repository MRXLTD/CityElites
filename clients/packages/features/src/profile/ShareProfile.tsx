import { t } from '@collabhub/i18n';
import { BarButton, useToast } from '@collabhub/ui';

/** Phones and tablets open their own share sheet; elsewhere the link is copied (user decision 2026-12-26). */
export function ShareProfile({ username, name }: { username: string; name: string }) {
  const toast = useToast();
  const share = () => {
    const url = `${window.location.origin}/${username}`;
    if (typeof navigator.share === 'function' && window.matchMedia('(pointer: coarse)').matches) {
      // Closing the sheet without sending is no fault.
      void navigator.share({ title: name, url }).catch(() => undefined);
      return;
    }
    void navigator.clipboard?.writeText(url).then(() => toast.show(t('profile.shared')), () => undefined);
  };
  return <BarButton icon="share" label={t('profile.share')} onClick={share} />;
}
