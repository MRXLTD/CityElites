import { t } from '@collabhub/i18n';
import { useMe } from '../session';

/** Creators write to Member support, brands to Support (user decision 2026-12-25). */
export function useSupportName(): string {
  const me = useMe();
  return t(me.data?.account_type === 'brand' ? 'me.supportRowBrand' : 'me.supportRow');
}
