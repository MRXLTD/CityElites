import { t } from '@collabhub/i18n';
import { Card, Icon, ListRow, PageHeader, type IconName } from '@collabhub/ui';
import { useLogout, useMe } from '../session';

/**
 * Settings, laid out like iOS Settings: one list for creators and brands
 * (user decisions 2026-12-19, 2026-12-23 and 2026-12-25). Only the second row
 * differs: a creator's card, a brand's locations. The profile itself is Me.
 */
export function MeScreen({
  onLoggedOut,
  onSettings,
  onAccount,
  onLocations,
  onCardSettings,
  onPrivacy,
  onSupport,
}: {
  onLoggedOut: () => void;
  onSettings: () => void;
  onAccount: () => void;
  onLocations: () => void;
  onCardSettings: () => void;
  onPrivacy: () => void;
  onSupport: () => void;
}) {
  const me = useMe();
  const logout = useLogout();
  const brand = me.data?.account_type === 'brand';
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
        <Card tone="list" padding="none">
          {row('user', t('me.accountRow'), onAccount)}
          {brand ? row('pin', t('me.locationsRow'), onLocations) : null}
          {me.data?.account_type === 'influencer' ? row('card', t('me.cardRow'), onCardSettings) : null}
          {row('gear', t('me.settings'), onSettings)}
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
    </div>
  );
}
