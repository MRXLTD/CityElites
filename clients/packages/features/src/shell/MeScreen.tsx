import { t } from '@collabhub/i18n';
import { Avatar, Card, Icon, ListRow, PageHeader, type IconName } from '@collabhub/ui';
import { useNotifications } from '../activity/queries';
import { useLogout, useMe } from '../session';

/** Me, laid out like iOS Settings: the account, then grouped rows. */
export function MeScreen({ title, showAccount = true, onLoggedOut, onSettings, onActivity, onAccount, onProfile, onLocations, onCardSettings, onSupport }: { title?: string; showAccount?: boolean; onSupport?: () => void; onLoggedOut: () => void; onSettings?: () => void; onActivity?: () => void; onAccount?: () => void; onProfile?: (username: string) => void; onLocations?: () => void; onCardSettings?: () => void }) {
  const me = useMe();
  const logout = useLogout();
  const notes = useNotifications();
  const unread = notes.data?.unread ?? 0;
  const row = (icon: IconName, title: string, onClick?: () => void, trailing?: React.ReactNode) =>
    onClick ? (
      <ListRow
        title={title}
        leading={
          <span className="flex size-8 items-center justify-center rounded-round bg-action-gradient text-action-fg">
            <Icon name={icon} size="sm" />
          </span>
        }
        trailing={
          <>
            {trailing}
            <Icon name="chevron" size="sm" className="text-fg-muted" />
          </>
        }
        onClick={onClick}
      />
    ) : null;

  // Brands are known by their business; creators see their own name.
  const shownName = me.data?.account_type === 'brand' ? me.data.display_name : (me.data?.name ?? '');

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader title={title ?? (me.data?.account_type === 'brand' ? t('house.nav.house') : t('me.title'))} />
      <div className="flex flex-col gap-6 px-4 md:px-8">
        {me.data && showAccount ? (
          <Card className="flex items-center gap-4">
            <Avatar name={shownName} src={me.data.image_url ?? undefined} size="lg" />
            <div className="min-w-0">
              <p className="truncate font-display text-2xl ch-head">{shownName}</p>
              <p className="truncate text-sm text-fg-muted">@{me.data.username}</p>
              <p className="truncate text-sm text-fg-muted">{me.data.email}</p>
            </div>
          </Card>
        ) : null}
        {/* Order and words (user decision 2026-12-19). */}
        <Card tone="list" padding="none">
          {/* Not on /settings (user decision 2026-12-19): the sidebar and Home's bell lead there. */}
          {showAccount && onActivity && row('bell', t('me.activity'), onActivity, unread > 0 ? <span className="flex h-6 min-w-6 items-center justify-center rounded-round bg-action-gradient px-2 text-xs text-action-fg">{unread}</span> : undefined)}
          {me.data?.account_type === 'brand' && onProfile ? row('star', t('me.profileRow'), () => onProfile(me.data!.username)) : null}
          {row('user', t('me.accountRow'), onAccount)}
          {me.data?.account_type === 'brand' ? row('pin', t('me.locationsRow'), onLocations) : null}
          {me.data?.account_type === 'influencer' && onCardSettings ? row('card', t('me.cardRow'), onCardSettings) : null}
          {row('gear', t('me.settings'), onSettings)}
          {row('mail', t('me.supportRow'), onSupport)}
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
