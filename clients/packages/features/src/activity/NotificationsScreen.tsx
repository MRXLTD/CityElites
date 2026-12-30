import { t } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Button, Card, Columns, EmptyState, Icon, PageHeader, type IconName, SkeletonRows } from '@collabhub/ui';
import { useEffect, useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { formatSlot, formatWhen } from '../format';
import { useMarkAllRead, useNotifications } from './queries';

/** What a notification about nobody is about. */
const iconOf = (type: string): IconName =>
  /rated|rating/.test(type) ? 'star' : /deliver/.test(type) ? 'camera' : /support/.test(type) ? 'chat' : /remind|today|date|schedul/.test(type) ? 'calendar' : /invitation|tonight/.test(type) ? 'gift' : /plan/.test(type) ? 'gem' : 'bell';

/**
 * Behind the bell on Home (user decision 2026-12-30): what waits for an answer
 * first, until it is done, with the button that leads there; then what happened.
 * Never a message: those are in the Inbox. Opening the page counts as seeing it.
 */
export function NotificationsScreen({ onBack, onSettings, onOpen }: { onBack: () => void; onSettings: () => void; onOpen: (url: string) => void }) {
  const q = useNotifications();
  const { mutate: markRead } = useMarkAllRead();
  const unread = q.data?.unread ?? 0;
  // What was new when the page opened keeps its dot while one looks at it.
  const [seen, setSeen] = useState<ReadonlySet<string>>(new Set());
  useEffect(() => {
    if (!q.data) return;
    const fresh = [...q.data.waiting.filter((w) => w.new).map((w) => w.code), ...q.data.data.filter((n) => !n.read).map((n) => String(n.id))];
    if (fresh.length) setSeen((had) => new Set([...had, ...fresh]));
  }, [q.data]);
  useEffect(() => {
    if (unread > 0) {
      const id = window.setTimeout(() => markRead(), 1500);
      return () => window.clearTimeout(id);
    }
  }, [unread, markRead]);
  const waiting = q.data?.waiting ?? [];
  const earlier = q.data?.data ?? [];

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('activity.eyebrow')} title={t('activity.title')} onBack={onBack} backLabel={t('common.back')} actions={<BarButton icon="gear" label={t('activity.settings')} onClick={onSettings} />} />
      <div className="flex flex-col gap-8 px-5 md:px-8">
        {q.isPending ? <SkeletonRows count={6} lead="round" title /> : null}
        {q.isError ? <Banner>{errorMessage(q.error)}</Banner> : null}
        {waiting.length || earlier.length ? (
        <Columns>
        {waiting.length ? (
          <Part title={t('activity.waiting')}>
            {waiting.map((w, i) => (
              <Row key={w.code} photo={<Photo name={w.name} src={w.image_url} elite={w.elite} />} title={w.title} detail={[w.invitation, w.starts_at ? formatSlot(w.starts_at, w.any_time) : null].filter(Boolean).join(' · ')} fresh={seen.has(w.code)}>
                <Button size="sm" variant={i === 0 ? 'primary' : 'secondary'} aria-label={`${w.button}: ${w.title}`} className="h-9 shrink-0 max-md:mt-3 max-md:self-start md:self-center" onClick={() => onOpen(w.url)}>
                  {w.button}
                </Button>
              </Row>
            ))}
          </Part>
        ) : null}
        {earlier.length ? (
          <Part title={waiting.length ? t('activity.earlier') : undefined}>
            {earlier.map((n) => {
              const url = n.url;
              return (
                <Row
                  key={n.id}
                  photo={n.subject || n.image_url ? <Photo name={n.subject?.name ?? n.title} src={n.image_url} elite={n.subject?.elite} /> : <Sign icon={iconOf(n.type)} />}
                  // The name first, then what happened (user decision 2026-12-19).
                  title={n.action ? `${n.headline} ${n.action}` : n.headline}
                  detail={[n.body, formatWhen(n.created_at)].filter(Boolean).join(' · ')}
                  fresh={seen.has(String(n.id))}
                  onClick={url ? () => onOpen(url) : undefined}
                />
              );
            })}
          </Part>
        ) : null}
        </Columns>
        ) : null}
        {q.isSuccess && !waiting.length && !earlier.length ? (
          <Card padding="none">
            <EmptyState icon="bell" title={t('activity.emptyTitle')} body={t('activity.emptyBody')} />
          </Card>
        ) : null}
      </div>
    </div>
  );
}

function Part({ title, children }: { title?: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-3">
      {title ? <h2 className="font-display text-xl ch-head tracking-tight">{title}</h2> : null}
      <Card padding="none" className="overflow-hidden">
        <ul className="ch-rows">{children}</ul>
      </Card>
    </section>
  );
}

const Photo = ({ name, src, elite }: { name: string; src: string | null; elite?: boolean }) => <Avatar size="sm" name={name} src={src ?? undefined} elite={elite} />;

const Sign = ({ icon }: { icon: IconName }) => (
  <span aria-hidden="true" className="flex size-12 shrink-0 items-center justify-center rounded-round bg-surface-raised text-accent">
    <Icon name={icon} />
  </span>
);

function Row({ photo, title, detail, fresh, onClick, children }: { photo: ReactNode; title: string; detail: string; fresh: boolean; onClick?: () => void; children?: ReactNode }) {
  const body = (
    <>
      {photo}
      <span className="flex min-w-0 flex-1 flex-col py-0.5 md:flex-row md:gap-4">
      <span className="flex min-w-0 flex-1 flex-col">
        <span className="flex items-start gap-3">
          <span className="line-clamp-2 min-w-0 flex-1 font-display text-base leading-snug text-fg">{title}</span>
          {fresh ? <span role="img" aria-label={t('activity.isNew')} className="mt-1.5 size-2.5 shrink-0 rounded-round bg-badge" /> : null}
        </span>
        <span className="mt-0.5 line-clamp-2 text-sm text-fg-muted">{detail}</span>
      </span>
        {children}
      </span>
    </>
  );
  const cls = 'flex w-full items-start gap-4 p-4 text-left';
  return (
    <li>
      {onClick ? (
        <button type="button" onClick={onClick} className={`${cls} tap outline-focus transition-colors transition-base hover:bg-surface-raised active:bg-surface-raised focus-visible:outline-2`}>
          {body}
        </button>
      ) : (
        <div className={cls}>{body}</div>
      )}
    </li>
  );
}
