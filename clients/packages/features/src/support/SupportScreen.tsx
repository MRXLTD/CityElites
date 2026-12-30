import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Column, Columns, Icon, ListRow, PageHeader, Pill, RedCount, Skeleton, TextArea, cx } from '@collabhub/ui';
import { useRef, useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { formatWhen } from '../format';
import { useMe } from '../session';
import { useSupportName } from './name';
import { useOpenTicket, useTickets } from './queries';

/**
 * Settings → Member support (brands: Support), a place of its own again (user
 * decision 2026-12-30): the conversations with our team, and below them a new
 * request, which begins with what it is about.
 */
export function SupportScreen({ onBack, onOpen }: { onBack: () => void; onOpen: (code: string, fresh?: boolean) => void }) {
  const supportName = useSupportName();
  const me = useMe();
  const tickets = useTickets();
  const open = useOpenTicket();
  const [topic, setTopic] = useState<string | null>(null);
  const [body, setBody] = useState('');
  const [attachment, setAttachment] = useState<File | null>(null);
  const picker = useRef<HTMLInputElement>(null);
  const earlier = tickets.data?.data ?? [];

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (topic) open.mutate({ topic, body, attachment }, { onSuccess: (thread) => onOpen(thread.code, true) });
  };

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('support.eyebrow')} title={supportName} onBack={onBack} backLabel={t('common.back')} />
      <Columns className="px-5 md:px-8">
        {tickets.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
        {tickets.isError ? <Banner>{errorMessage(tickets.error)}</Banner> : null}
        {earlier.length ? (
          <section className="flex flex-col gap-3">
            <h2 className="font-display text-xl ch-head tracking-tight">{t('support.yours')}</h2>
            <Card tone="list" padding="none">
              {earlier.map((r) => (
                <ListRow
                  key={r.code}
                  title={r.topic ?? r.subject}
                  subtitle={r.last_message ?? r.subject}
                  tag={r.open ? <span className="text-xs text-fg-muted">{formatWhen(r.last_at)}</span> : <Pill state="neutral">{t('support.closed')}</Pill>}
                  trailing={r.unread > 0 ? <RedCount count={r.unread} label={t('support.unread', { count: r.unread })} /> : <Icon name="chevron" size="sm" className="text-fg-muted" />}
                  onClick={() => onOpen(r.code)}
                />
              ))}
            </Card>
          </section>
        ) : null}
        <form onSubmit={submit}>
          <Columns layout={earlier.length ? 'stack' : 'even'} gap="close">
          <Column>
          <div className="flex flex-col gap-1">
            {earlier.length ? <h2 className="font-display text-xl ch-head tracking-tight">{t('support.fresh')}</h2> : null}
            <p className="text-fg-muted">{me.data?.email ? t('support.intro', { email: me.data.email }) : t('support.introNoEmail')}</p>
          </div>
          {open.isError ? <Banner>{errorMessage(open.error)}</Banner> : null}
          <fieldset className="flex flex-col gap-2">
            <legend className="mb-2 text-sm text-fg-muted">{t('support.topic')}</legend>
            <div className="flex flex-wrap gap-2">
              {(tickets.data?.topics ?? []).map((o) => (
                <button
                  key={o.key}
                  type="button"
                  aria-pressed={topic === o.key}
                  onClick={() => setTopic(o.key)}
                  className={cx('tap rounded-control px-4 py-2.5 text-sm ring-1 outline-focus transition-colors transition-base active:scale-95 focus-visible:outline-2', topic === o.key ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border')}
                >
                  {o.label}
                </button>
              ))}
            </div>
          </fieldset>
          </Column>
          <Column>
          <TextArea label={t('support.message')} value={body} onChange={(e) => setBody(e.target.value)} rows={8} required minLength={10} maxLength={4000} />
          <input
            ref={picker}
            type="file"
            className="sr-only"
            aria-label={t('support.attach')}
            accept="image/jpeg,image/png,image/webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip"
            onChange={(e) => setAttachment(e.target.files?.[0] ?? null)}
          />
          {attachment ? (
            <div className="flex items-center justify-between gap-3 rounded-md bg-surface px-4 py-2 text-sm ring-1 ring-border">
              <span className="min-w-0 truncate">{t('inbox.attached')}: {attachment.name}</span>
              <button type="button" onClick={() => { setAttachment(null); if (picker.current) picker.current.value = ''; }} aria-label={t('inbox.removeAttachment')} className="text-fg-muted outline-focus focus-visible:outline-2">
                <Icon name="close" size="sm" />
              </button>
            </div>
          ) : (
            <Button type="button" variant="secondary" arrow={false} className="self-start" onClick={() => picker.current?.click()}>
              {t('support.attach')}
            </Button>
          )}
          <Button type="submit" size="lg" disabled={open.isPending || !topic || body.trim().length < 10}>
            {t('support.send')}
          </Button>
          </Column>
          </Columns>
        </form>
      </Columns>
    </div>
  );
}
