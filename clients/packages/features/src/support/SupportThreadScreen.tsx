import { t } from '@collabhub/i18n';
import { Banner, Button, HeaderGlass, Icon, Sheet, Skeleton, cx, useToast } from '@collabhub/ui';
import { useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { Bubble } from '../inbox/ThreadScreen';
import { SupportAvatar } from './SupportAvatar';
import { useCloseTicket, useSupportReply, useSupportThread } from './queries';

/**
 * One Support request as a conversation with the team (the booking chat's
 * look). Either side may close it; a closed request stays readable but takes
 * no more messages and cannot be reopened (user decision 2026-12-18).
 */
export function SupportThreadScreen({ code, onBack }: { code: string; onBack: () => void }) {
  const query = useSupportThread(code);
  const reply = useSupportReply(code);
  const close = useCloseTicket(code);
  const toast = useToast();
  const [body, setBody] = useState('');
  const [attachment, setAttachment] = useState<File | null>(null);
  const [confirming, setConfirming] = useState(false);
  const picker = useRef<HTMLInputElement>(null);
  const end = useRef<HTMLDivElement>(null);
  const thread = query.data;
  const qc = useQueryClient();
  const lastId = thread?.messages[thread.messages.length - 1]?.id;

  useEffect(() => {
    end.current?.scrollIntoView({ block: 'end' });
    // Reading it takes the red marks away.
    if (lastId) for (const key of [['inbox', 'summary'], ['support', 'list']]) void qc.invalidateQueries({ queryKey: key });
  }, [lastId, qc]);

  const reset = () => {
    setBody('');
    setAttachment(null);
    if (picker.current) picker.current.value = '';
  };

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (!body.trim() && !attachment) return;
    reply.mutate({ body, attachment }, { onSuccess: reset });
  };

  const closedLine = thread && !thread.open
    ? t(thread.closed_by === 'support' ? 'support.closedBySupport' : 'support.closedByYou', { date: thread.closed_at ? formatDay(thread.closed_at) : '' })
    : '';

  return (
    <div className="flex thread-height flex-col md:-mb-10 md:h-dvh">
      <div className="flex-1 overflow-y-auto">
        <header className="sticky top-0 z-10 px-3 pb-3 pt-safe">
          <HeaderGlass />
          <div className="mx-auto flex h-16 w-full max-w-6xl items-center gap-3 pt-3">
            <button type="button" onClick={onBack} aria-label={t('common.back')} className="tap flex size-12 shrink-0 items-center justify-center rounded-round text-accent outline-focus focus-visible:outline-2">
              <Icon name="back" size="lg" />
            </button>
            <SupportAvatar size="sm" />
            <span className="min-w-0 flex-1">
              <span className="block truncate font-display text-lg leading-tight">{t('support.name')}</span>
              <span className="block truncate text-sm text-fg-muted">{thread?.topic ?? thread?.subject ?? ''}</span>
            </span>
            {thread?.open ? (
              <Button size="bar" variant="secondary" arrow={false} onClick={() => setConfirming(true)}>
                {t('support.close')}
              </Button>
            ) : null}
          </div>
        </header>

        <div className="mx-auto w-full max-w-6xl px-4 py-4 md:px-6">
          {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
          {query.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
          <ul className="flex flex-col gap-3" aria-live="polite">
            {(thread?.messages ?? []).map((m, i, all) => (
              <Bubble
                key={m.id}
                m={m}
                seen={(thread?.staff_read_up_to ?? 0) >= m.id && m === all.findLast((x) => x.mine)}
                label={m.staff && (i === 0 || !all[i - 1]?.staff) ? t('support.name') : undefined}
                onUnsend={() => undefined}
                onEdit={() => undefined}
              />
            ))}
          </ul>
          <div ref={end} />
        </div>
      </div>

      <div className="mx-auto w-full max-w-6xl px-3 pb-4 md:px-4">
        {reply.isError ? <Banner className="mb-2">{errorMessage(reply.error)}</Banner> : null}
        {attachment ? (
          <div className="mb-2 flex items-center justify-between gap-3 rounded-md bg-surface px-4 py-2 text-sm ring-1 ring-border">
            <span className="min-w-0 truncate">{t('inbox.attached')}: {attachment.name}</span>
            <button type="button" onClick={() => setAttachment(null)} aria-label={t('inbox.removeAttachment')} className="text-fg-muted outline-focus focus-visible:outline-2">
              <Icon name="close" size="sm" />
            </button>
          </div>
        ) : null}
        {thread && !thread.open ? (
          <p className="px-6 pt-2 pb-6 text-center text-sm text-fg-muted">{closedLine}</p>
        ) : thread ? (
          <form onSubmit={submit} className="glass flex items-end gap-2 rounded-xl p-1.5 shadow-md ring-1 ring-border">
            <input
              ref={picker}
              type="file"
              className="sr-only"
              aria-label={t('support.attach')}
              accept="image/jpeg,image/png,image/webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip"
              onChange={(e) => setAttachment(e.target.files?.[0] ?? null)}
            />
            <button
              type="button"
              onClick={() => picker.current?.click()}
              aria-label={t('support.attach')}
              className={cx('tap flex size-11 shrink-0 items-center justify-center rounded-round bg-surface-raised outline-focus active:scale-95 focus-visible:outline-2', attachment ? 'text-accent' : 'text-fg')}
            >
              <Icon name="plus" />
            </button>
            <textarea
              value={body}
              onChange={(e) => setBody(e.target.value)}
              rows={1}
              maxLength={4000}
              aria-label={t('inbox.compose')}
              placeholder={t('inbox.compose')}
              className="max-h-32 min-h-11 flex-1 resize-none bg-transparent px-2 py-2.5 text-base text-fg outline-none placeholder:text-fg-subtle"
            />
            <button
              type="submit"
              aria-label={t('inbox.send')}
              disabled={reply.isPending || (!body.trim() && !attachment)}
              className="tap flex size-11 shrink-0 items-center justify-center rounded-round bg-action-gradient text-action-fg outline-focus active:scale-95 focus-visible:outline-2 disabled:opacity-40"
            >
              <Icon name="send" />
            </button>
          </form>
        ) : null}
      </div>

      <Sheet
        open={confirming}
        onOpenChange={setConfirming}
        title={t('support.closeTitle')}
        closeLabel={t('common.close')}
        footer={
          <Button
            size="lg"
            className="w-full"
            disabled={close.isPending}
            onClick={() => close.mutate(undefined, { onSuccess: () => setConfirming(false), onError: (er) => toast.show(errorMessage(er), 'error') })}
          >
            {t('support.closeConfirm')}
          </Button>
        }
      >
        <p className="text-fg-muted">{t('support.closeBody')}</p>
      </Sheet>
    </div>
  );
}
