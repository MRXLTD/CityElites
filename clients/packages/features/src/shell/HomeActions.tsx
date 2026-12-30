import { t } from '@collabhub/i18n';
import { Avatar, BarButton } from '@collabhub/ui';
import { useUnread } from '../inbox/queries';
import { useMe } from '../session';

/** At the top right of Home, for creators and brands: the bell with how many notifications are new, and one's own photo, the way to the profile (user decision 2026-12-30). */
export function HomeActions({ onBell, onProfile }: { onBell: () => void; onProfile: () => void }) {
  const me = useMe().data;
  const news = useUnread().data?.updates ?? 0;
  return (
    <>
      <BarButton icon="bell" label={news ? t('activity.bellNew', { count: news }) : t('activity.title')} count={news} onClick={onBell} />
      <button type="button" aria-label={t('home.yourProfile')} onClick={onProfile} className="tap flex rounded-round outline-focus active:scale-95 focus-visible:outline-2">
        {me ? <Avatar name={me.display_name} src={me.image_url ?? undefined} size="sm" elite={me.elite} /> : null}
      </button>
    </>
  );
}
