import { t } from '@collabhub/i18n';
import { Avatar, Card, ClockGlass, Icon, ListRow, PageHeader, QuietLink, RedCount, useWide, type IconName } from '@collabhub/ui';
import { useState } from 'react';
import { useUnread } from '../inbox/queries';
import { useLogout, useMe } from '../session';
import { BrandSheet } from '../team/BrandSheet';

/**
 * Settings, laid out like iOS Settings: one list for creators and brands
 * (user decisions 2026-12-19, 2026-12-23 and 2026-12-25). Only what follows
 * Your profile differs: a creator's card, a brand's team and locations, and its
 * plan after App settings (U 2026-12-26). Where one login may hold several brands,
 * the one shown stands above it and changes to another. On phones this is Me, as in
 * the iPhone app: no title, the way to one's own profile first (U 2026-12-26);
 * beside the menu Me is the profile itself.
 */
export function MeScreen({
  onLoggedOut,
  onProfile,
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
  /** One's own profile, as others see it. */
  onProfile: () => void;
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
  const unread = useUnread().data;
  const elsewhere = (unread?.elsewhere ?? 0) > 0;
  const brand = me.data?.account_type === 'brand';
  const wide = useWide();
  const manages = brand && me.data?.access !== 'staff';
  const several = brand && me.data?.several_brands === true;
  const row = (icon: IconName, title: string, onClick: () => void, count = 0) => (
    <ListRow
      key={icon}
      title={title}
      leading={
        <span className="flex size-8 items-center justify-center rounded-round bg-action-gradient text-action-fg">
          <Icon name={icon} size="sm" />
        </span>
      }
      trailing={
        <span className="flex items-center gap-3">
          <RedCount count={count} label={t('support.unread', { count })} />
          <Icon name="chevron" size="sm" className="text-fg-muted" />
        </span>
      }
      onClick={onClick}
    />
  );

  const rows = [
    row('user', t('me.accountRow'), onAccount),
    manages && row('users', t('me.teamRow'), onTeam),
    manages && row('pin', t('me.locationsRow'), onLocations),
    row('gear', t('me.settings'), onSettings),
    me.data?.account_type === 'influencer' && row('card', t('me.cardRow'), onCardSettings),
    manages && row('card', t('plan.title'), onPlan),
    row('shield', t('me.privacyRow'), onPrivacy),
    row('mail', t(brand ? 'me.supportRowBrand' : 'me.supportRow'), onSupport, unread?.support),
  ].filter((r) => !!r);

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <div className="contents max-md:hidden">
        <PageHeader eyebrow={t('me.eyebrow')} title={t('nav.settings')} />
      </div>
      <div className="contents md:hidden">
        <ClockGlass />
        <h1 className="sr-only">{t('nav.me')}</h1>
        <div className="mb-5 pt-safe" />
      </div>
      <div className="flex flex-col gap-6 px-5 md:px-8">
        {me.data ? (
          <Card tone="list" padding="none" className="md:hidden">
            <button type="button" onClick={onProfile} className="tap flex w-full items-center gap-4 p-4 text-left outline-focus focus-visible:outline-2">
              <Avatar name={me.data.display_name} src={me.data.image_url ?? undefined} size="md" elite={me.data.elite} />
              <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="truncate font-display text-xl text-fg">{me.data.display_name}</span>
                <span className="truncate text-sm text-fg-muted">@{me.data.username}</span>
                <span className="text-sm text-accent">{t('account.viewProfile')}</span>
              </span>
              <Icon name="chevron" size="sm" className="text-fg-muted" />
            </button>
          </Card>
        ) : null}
        {several && me.data ? (
          <Card tone="list" padding="none">
            <ListRow
              title={me.data.display_name}
              subtitle={me.data.email}
              leading={<Avatar name={me.data.display_name} src={me.data.image_url ?? undefined} size="sm" />}
              trailing={
                <span className="flex items-center gap-3">
                  {elsewhere ? <span role="img" aria-label={t('brands.news')} className="size-2.5 rounded-round bg-action" /> : null}
                  <Icon name="switch" size="sm" className="text-fg-muted" label={t('brands.change')} />
                </span>
              }
              onClick={() => setBrands(true)}
            />
          </Card>
        ) : null}
        {/* Side by side where a row across the page would be empty (user decision 2026-12-30). */}
        {wide ? (
          <div className="grid grid-cols-2 gap-3">
            {rows.map((r) => <Card key={r.key} tone="list" padding="none">{r}</Card>)}
          </div>
        ) : (
          <Card tone="list" padding="none">{rows}</Card>
        )}
        {/* A small link, like "Leave"; from desktop up it sits under the sidebar's account (user decision 2026-12-19). */}
        <QuietLink className="-mt-4 self-center lg:hidden" onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })} disabled={logout.isPending}>{t('auth.logout')}</QuietLink>
      </div>
      {several ? <BrandSheet open={brands} onOpenChange={setBrands} onChanged={onBrand} /> : null}
    </div>
  );
}
