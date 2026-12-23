import { t } from '@collabhub/i18n';
import { Avatar, Card, EmptyState, Icon, Skeleton } from '@collabhub/ui';
import { formatRelative } from '../format';
import { useNotifications } from './queries';

type Row = NonNullable<ReturnType<typeof useNotifications>['data']>['data'][number];

const tone = (type: string) =>
  /declin|cancel|no_show|expired/.test(type) ? 'text-negative' : /confirm|accept|complet|approved|checked_in/.test(type) ? 'text-positive' : 'text-accent';

/** The notification history, as grouped rows. Shared by the Activity screen and Home. */
export function ActivityList({ limit, onOpen }: { limit?: number; onOpen: (url: string) => void }) {
  const q = useNotifications();
  const rows: Row[] = (q.data?.data ?? []).slice(0, limit ?? 30);
  if (q.isPending) return <Skeleton className="h-40 rounded-lg" />;
  if (rows.length === 0) {
    return (
      <Card padding="none">
        <EmptyState icon="bell" title={t('activity.emptyTitle')} body={t('activity.emptyBody')} />
      </Card>
    );
  }
  return (
    <Card tone="list" padding="none">
      {rows.map((n) => (
        <button
          key={n.id}
          type="button"
          disabled={!n.url}
          onClick={() => n.url && onOpen(n.url)}
          className="tap flex w-full items-start gap-3 px-4 py-3.5 text-left outline-focus transition-colors transition-base hover:bg-surface-raised active:bg-surface-raised focus-visible:outline-2 disabled:cursor-default"
        >
          {/* A member's current photo (initials without one); system rows get a tile the same size, so rows line up. */}
          {n.image_url || n.subject ? (
            <Avatar name={n.subject?.name ?? n.title} src={n.image_url ?? undefined} elite={n.subject?.elite} />
          ) : (
            <span className={`flex size-16 shrink-0 items-center justify-center rounded-round bg-surface-raised ring-1 ring-border ${tone(n.type)}`}>
              <Icon name={n.type === 'message' ? 'chat' : 'bell'} />
            </span>
          )}
          <span className="min-w-0 flex-1">
            <span className="flex items-baseline gap-2">
              <span className="min-w-0 flex-1 truncate font-display text-base text-fg">{n.headline}</span>
              <span className="shrink-0 text-xs text-fg-muted">{formatRelative(n.created_at)}</span>
            </span>
            {/* The name first, then what happened (user decision 2026-12-19). */}
            {n.action ? <span className="mt-0.5 line-clamp-2 block text-sm text-fg">{n.action}</span> : null}
            {n.body ? <span className="mt-0.5 line-clamp-2 block text-sm text-fg-muted">{n.body}</span> : null}
          </span>
          {!n.read ? <span aria-hidden="true" className="mt-2 size-2.5 shrink-0 rounded-round bg-accent" /> : null}
        </button>
      ))}
    </Card>
  );
}
