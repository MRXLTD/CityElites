import { t } from '@collabhub/i18n';
import { PageHeader, SkeletonTiles } from '@collabhub/ui';
import { useMe } from '../session';
import { HomeActions } from './HomeActions';

/** A brand's Home before it is there: while its numbers load, and before that while the brands' pages themselves do. */
export function DeskLoading({ onBell, onProfile }: { onBell: () => void; onProfile: () => void }) {
  const me = useMe();
  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader scrolls eyebrow={t('house.deskSubtitle')} title={t('house.deskGreeting', { name: me.data?.display_name ?? '' })} actions={<HomeActions onBell={onBell} onProfile={onProfile} />} />
      <div className="px-5 md:px-8"><SkeletonTiles /></div>
    </div>
  );
}
