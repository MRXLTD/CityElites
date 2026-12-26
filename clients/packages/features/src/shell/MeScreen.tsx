import { t } from '@collabhub/i18n';
import { Avatar, Card, Icon, ListRow, PageHeader, type IconName } from '@collabhub/ui';
import { useState } from 'react';
import { useUnread } from '../inbox/queries';
import { useLogout, useMe } from '../session';
import { BrandSheet } from '../team/BrandSheet';

/**
 * Settings, laid out like iOS Settings: one list for creators and brands
 * (user decisions 2026-12-19, 2026-12-23 and 2026-12-25). Only what follows
 * Your profile differs: a creator's card, a brand's team and locations, and its
 * plan after App settings (U 2026-12-26). Where one login may hold several brands,
 * the one shown stands above it and changes to another. The profile itself is Me.
 */
export function MeScreen({
  onLoggedOut,
  onSettings,
  onAccount,
  onTeam,
  onLocations,
  onPlan,
  onCardSettings,
  onPrivacy,
  onSupport,
  onBrand,
}: {
  onLoggedOut: () => void;
  onSettings: () => void;
  onAccount: () => void;
  onTeam: () => void;
  onLocations: () => void;
  onPlan: () => void;
  onCardSettings: () => void;
  onPrivacy: () => void;
  onSupport: () => void;
  /** Another brand is shown now. */
  onBrand: () => void;
}) {
  const me = useMe();
  const logout = useLogout();
  const [brands, setBrands] = useState(false);
  const elsewhere = (useUnread().data?.elsewhere ?? 0) > 0;
  const brand = me.data?.account_type === 'brand';
  const several = brand && me.data?.several_brands === true;
  const row = (icon: IconName, title: string, onClick: () => void) => (
    <ListRow
      title={title}
      leading={
        <span className="flex size-8 items-center justify-center rounded-round bg-action-gradient text-action-fg">
          <Icon name={icon} size="sm" />
        </span>
      }
      trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />}
      onClick={onClick}
    />
  );

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('me.eyebrow')} title={t('nav.settings')} />
      <div className="flex flex-col gap-6 px-5 md:px-8">
        {several && me.data ? (
          <Card tone="list" padding="none">
            <ListRow
              title={me.data.display_name}
              subtitle={me.data.email}
              leading={<Avatar name={me.data.display_name} src={me.data.image_url ?? undefined} size="sm" />}
              trailing={
                <span className="flex items-center gap-3">
                  {elsewhere ? <span role="img" aria-label={t('brands.news')} className="size-2.5 rounded-round bg-accent" /> : null}
                  <Icon name="switch" size="sm" className="text-fg-muted" label={t('brands.change')} />
                </span>
              }
              onClick={() => setBrands(true)}
            />
          </Card>
        ) : null}
        <Card tone="list" padding="none">
          {row('user', t('me.accountRow'), onAccount)}
          {brand ? row('users', t('me.teamRow'), onTeam) : null}
          {brand ? row('pin', t('me.locationsRow'), onLocations) : null}
          {me.data?.account_type === 'influencer' ? row('card', t('me.cardRow'), onCardSettings) : null}
          {row('gear', t('me.settings'), onSettings)}
          {brand ? row('gem', t('plan.title'), onPlan) : null}
          {row('shield', t('me.privacyRow'), onPrivacy)}
          {row('mail', t(brand ? 'me.supportRowBrand' : 'me.supportRow'), onSupport)}
        </Card>
        {/* A small link, like "Leave"; from desktop up it sits under the sidebar's account (user decision 2026-12-19). */}
        <button
          type="button"
          onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}
          disabled={logout.isPending}
          className="self-start px-1 lg:hidden text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2"
        >
          {t('auth.logout')}
        </button>
      </div>
      {several ? <BrandSheet open={brands} onOpenChange={setBrands} onChanged={onBrand} /> : null}
    </div>
  );
}
