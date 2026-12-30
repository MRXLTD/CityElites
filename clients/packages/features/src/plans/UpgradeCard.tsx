import { t } from '@collabhub/i18n';
import { LockedCard } from '@collabhub/ui';
import { useHouseOptions } from '../house/queries';
import { useGo } from '../links';
import { useMe } from '../session';

/** What each stands for, out of focus. */
const PHOTO = {
  live_invitations: 'hero-dining',
  invites: 'hero-phone',
  suggestions: 'hero-phone',
  club: 'hero-phone',
  locations: 'band-terrace',
  team: 'hero-chef',
  instant_book: 'band-bar',
} as const;
export type Upgrade = keyof typeof PHOTO;

/** The cheapest plan that opens this for the brand; null while it has it, or no plan does. */
export function useUpgrade(feature: Upgrade): string | null {
  return useHouseOptions().data?.plan.upgrades.find((u) => u.feature === feature)?.plan ?? null;
}

/** In the place of what the brand's plan leaves out; a tap leads to the plans (user decision 2026-12-30). */
export function UpgradeCard({ feature, shape }: { feature: Upgrade; shape?: 'card' | 'row' | 'page' }) {
  const plan = useUpgrade(feature);
  const go = useGo();
  const staff = useMe().data?.access === 'staff';
  if (!plan) return null;
  return <LockedCard shape={shape} photo={`/gfx/images/site/${PHOTO[feature]}.webp`} title={t(staff ? 'plan.includedIn' : 'plan.upgradeTo', { plan })} body={t(`plan.opens.${feature}`)} onClick={staff ? undefined : () => go('/settings/plan')} />;
}
