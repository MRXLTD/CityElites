import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, EmptyState, Icon, NameLink, PageHeader, Sheet, SkeletonCard, useToast } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage, isPlanLimit } from '../errors';
import { figure, formatDay } from '../format';
import { UpgradeCard, useUpgrade } from '../plans/UpgradeCard';
import { Chips } from './Chips';
import { useContent, useContentFile } from './queries';

/**
 * Everything creators have delivered, booking by booking, to look through and download (user decision
 * 2026-12-31). A plan may leave it out: then the page says which one has it.
 */
export function ContentScreen({ invitation, onInvitation, onBack, onProfile, onBooking }: { /** Only what belongs to this one. */ invitation: string | null; onInvitation: (code: string | null) => void; onBack: () => void; onProfile: (username: string) => void; onBooking: (code: string) => void }) {
  const upgrade = useUpgrade('content');
  const content = useContent(invitation, !upgrade);
  const file = useContentFile();
  const toast = useToast();
  const [large, setLarge] = useState<{ url: string; name: string } | null>(null);
  const first = content.data?.pages[0];
  const all = content.data?.pages.flatMap((p) => p.data) ?? [];
  const download = () => file.mutate(invitation, { onError: (e) => toast.show(errorMessage(e), 'error') });

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader
        eyebrow={t('content.eyebrow')}
        title={t('content.title')}
        onBack={onBack}
        backLabel={t('common.back')}
        actions={all.length ? <Button size="bar" variant="secondary" disabled={file.isPending} onClick={download}>{t(file.isPending ? 'content.preparing' : 'content.download')}</Button> : undefined}
      />
      <div className="flex flex-col gap-6 px-5 md:px-8">
        {upgrade ? <UpgradeCard feature="content" shape="page" /> : isPlanLimit(content.error) ? <EmptyState icon="lock" title={t('plan.leftOut')} body={errorMessage(content.error)} /> : content.isError ? <Banner>{errorMessage(content.error)}</Banner> : (
          <>
            {first && first.invitations.length > 1 ? (
              <Chips items={[{ value: '', label: t('content.all') }, ...first.invitations.map((i) => ({ value: i.code, label: i.title }))]} selected={[invitation ?? '']} onToggle={(v) => onInvitation(v || null)} />
            ) : null}
            {content.isPending ? <div className="grid gap-4 md:grid-cols-2">{[0, 1, 2, 3].map((i) => <SkeletonCard key={i} />)}</div> : null}
            {first && all.length === 0 ? <EmptyState icon="camera" title={t('content.emptyTitle')} body={t('content.emptyBody')} /> : null}
            {all.length ? (
              <>
                {/* The booking gives no right to use it elsewhere (user decision 2026-12-30). */}
                <p className="text-sm text-fg-muted">{t('content.rights')}</p>
                <ul className="grid items-start gap-4 md:grid-cols-2">
                  {all.map((d) => (
                    <li key={d.booking}>
                      <Card padding="md" className="flex flex-col gap-4">
                        <div className="flex items-center gap-3">
                          <Avatar size="sm" name={d.creator.name} src={d.creator.image_url ?? undefined} elite={d.creator.elite} />
                          <div className="min-w-0 flex-1">
                            {d.creator.username ? <NameLink name={d.creator.name} onOpen={() => onProfile(d.creator.username!)} /> : <span className="block truncate font-display text-lg">{d.creator.name}</span>}
                            <button type="button" onClick={() => onBooking(d.booking)} className="tap block max-w-full truncate text-left text-sm text-fg-muted outline-focus hover:text-fg focus-visible:outline-2">
                              {d.delivered_at ? t('content.deliveredFor', { title: d.invitation.title, date: formatDay(d.delivered_at) }) : d.invitation.title}
                            </button>
                          </div>
                        </div>
                        {d.pictures.length ? (
                          <ul className="grid grid-cols-3 gap-2">
                            {d.pictures.map((p, i) => {
                              const name = t('content.pictureBy', { name: d.creator.name, n: i + 1 });
                              return (
                                <li key={p.id}>
                                  <button type="button" onClick={() => setLarge({ url: p.url, name })} className="tap block w-full rounded-md outline-focus focus-visible:outline-2">
                                    <img src={p.url} alt={name} loading="lazy" className="aspect-square w-full rounded-md object-cover ring-1 ring-border" />
                                  </button>
                                </li>
                              );
                            })}
                          </ul>
                        ) : null}
                        {d.links.length ? (
                          <ul className="flex flex-col gap-2 text-sm">
                            {d.links.map((url) => (
                              <li key={url}>
                                <a href={url} target="_blank" rel="noopener noreferrer" className="flex items-start gap-2 font-display break-all text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
                                  <Icon name="link" size="sm" className="mt-0.5" />
                                  {url}
                                </a>
                              </li>
                            ))}
                          </ul>
                        ) : null}
                      </Card>
                    </li>
                  ))}
                </ul>
                {content.hasNextPage ? <Button variant="secondary" className="self-center" disabled={content.isFetchingNextPage} onClick={() => void content.fetchNextPage()}>{t('content.more', { count: figure((first?.meta.total ?? 0) - all.length) })}</Button> : null}
              </>
            ) : null}
          </>
        )}
      </div>
      <Sheet open={large !== null} onOpenChange={(o) => !o && setLarge(null)} title={large?.name ?? ''} closeLabel={t('common.close')} footer={large ? <Button className="w-full" onClick={() => saveFile(large.url)}>{t('content.save')}</Button> : undefined}>
        {large ? <img src={large.url} alt={large.name} className="mx-auto max-w-full rounded-md" /> : null}
      </Sheet>
    </div>
  );
}

/** The picture as a file; it is our own address, so the browser takes the name from here. */
function saveFile(url: string) {
  const a = document.createElement('a');
  a.href = url;
  a.download = `${url.split('/').slice(-3).join('-')}.webp`;
  a.click();
}
