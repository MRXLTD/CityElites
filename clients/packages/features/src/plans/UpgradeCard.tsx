import { t } from '@collabhub/i18n';
import { LockedCard } from '@collabhub/ui';
import { useHouseOptions } from '../house/queries';
import { useGo } from '../links';
import { useMe } from '../session';

export type Upgrade = 'live_invitations' | 'bookings' | 'invites' | 'suggestions' | 'club' | 'locations' | 'team' | 'instant_book' | 'numbers' | 'advertisements' | 'results' | 'by_status' | 'content';

/** What opens this for the brand: the cheapest plan that does, with the words and the photo of the server; undefined while it has it, or no plan does. */
export function useUpgrade(feature: Upgrade) {
  return useHouseOptions().data?.plan.upgrades.find((u) => u.feature === feature);
}

/** In the place of what the brand's plan leaves out; a tap leads to the plans (user decision 2026-12-30). */
export function UpgradeCard({ feature, shape }: { feature: Upgrade; shape?: 'card' | 'row' | 'page' }) {
  const upgrade = useUpgrade(feature);
  const go = useGo();
  const staff = useMe().data?.access === 'staff';
  if (!upgrade) return null;
  return <LockedCard shape={shape} photo={upgrade.photo} title={t(staff ? 'plan.includedIn' : 'plan.upgradeTo', { plan: upgrade.plan })} body={upgrade.text} onClick={staff ? undefined : () => go('/settings/plan')} />;
}
