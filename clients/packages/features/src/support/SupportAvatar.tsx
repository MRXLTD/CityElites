import { t } from '@collabhub/i18n';
import { Avatar } from '@collabhub/ui';

/** Our team: the app's own icon, the crown in its own colour whatever accent a member chose (user decision 2026-12-26). */
export function SupportAvatar({ size }: { size?: 'sm' | 'md' }) {
  return <Avatar name={t('support.name')} src="/icon-192.png" size={size} />;
}
