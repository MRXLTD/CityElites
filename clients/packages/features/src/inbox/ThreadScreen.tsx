import { t, type MessageKey } from '@collabhub/i18n';
import { Avatar, Banner, Button, Icon, Skeleton } from '@collabhub/ui';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useThread, type ThreadMessage } from './queries';

const time = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });

function Bubble({ m, seen, onUnsend }: { m: ThreadMessage; seen: boolean; onUnsend: () => void }) {
  return (
    <li className={m.mine ? 'flex flex-col items-end' : 'flex flex-col items-start'}>
      <div
        className={
          m.mine
            ? 'max-w-xs md:max-w-md rounded-lg rounded-br-sm bg-action-gradient px-4 py-3 text-sm text-action-fg'
            : 'max-w-xs md:max-w-md rounded-lg rounded-bl-sm bg-surface px-4 py-3 text-sm text-fg ring-1 ring-inset ring-border'
        }
      >
        {m.photo_url ? <img src={m.photo_url} alt={t('inbox.photo')} className="mb-2 max-h-72 rounded-md object-cover" /> : null}
        {m.body ? <p className="whitespace-pre-wrap break-words">{m.body}</p> : null}
      </div>
      <p className="mt-1 flex items-center gap-2 text-xs text-fg-muted">
        {time.format(new Date(m.created_at))}
        {m.mine && seen ? <span>{t('inbox.seen')}</span> : null}
        {m.mine && m.changeable ? (
          <button type="button" onClick={onUnsend} className="underline outline-focus focus-visible:outline-2">
            {t('inbox.unsend')}
          </button>
        ) : null}
      </p>
    </li>
  );
}

export function ThreadScreen({ id, onBack, onOpenBooking }: { id: number; onBack: () => void; onOpenBooking: () => void }) {
  const { meta, messages, error, send, unsend } = useThread(id);
  const [body, setBody] = useState('');
  const [photo, setPhoto] = useState<File | null>(null);
  const end = useRef<HTMLDivElement>(null);
  const picker = useRef<HTMLInputElement>(null);
  const lastId = messages[messages.length - 1]?.id;

  useEffect(() => {
    end.current?.scrollIntoView({ block: 'end' });
  }, [lastId]);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (!body.trim() && !photo) return;
    send.mutate(
      { body, photo },
      {
        onSuccess: () => {
          setBody('');
          setPhoto(null);
          if (picker.current) picker.current.value = '';
        },
      },
    );
  };

  return (
    <div className="mx-auto flex thread-height lg:thread-height-lg max-w-3xl flex-col">
      <header className="glass flex items-center gap-3 border-b border-border px-4 py-3">
        <button type="button" onClick={onBack} aria-label={t('inbox.back')} className="rounded-pill p-2 outline-focus focus-visible:outline-2">
          <Icon name="back" />
        </button>
        {meta ? (
          <>
            <Avatar size="sm" name={meta.other.name} src={meta.other.image_url ?? undefined} />
            <div className="min-w-0 flex-1">
              <p className="truncate font-display font-bold">{meta.other.name}</p>
              <p className="truncate text-xs text-fg-muted">{meta.title}</p>
            </div>
            <Button variant="secondary" onClick={onOpenBooking}>
              {t('inbox.openBooking')}
            </Button>
          </>
        ) : (
          <Skeleton className="h-9 flex-1 rounded-pill" />
        )}
      </header>

      <div className="flex-1 overflow-y-auto px-5 py-4">
        {error && !meta ? <Banner>{t('inbox.loadError')}</Banner> : null}
        {!meta && !error ? <Skeleton className="h-24 rounded-lg" /> : null}
        <ul className="flex flex-col gap-3" aria-live="polite">
          {messages.map((m) => (
            <Bubble key={m.id} m={m} seen={(meta?.other_read_up_to ?? 0) >= m.id} onUnsend={() => unsend.mutate(m.id)} />
          ))}
        </ul>
        <div ref={end} />
      </div>

      <div className="px-4 pb-4">
        {send.isError ? <Banner>{errorMessage(send.error)}</Banner> : null}
        {meta && !meta.can_send ? (
          <Banner>{t(`inbox.lock.${meta.lock_reason ?? 'closed'}` as MessageKey)}</Banner>
        ) : (
          <form onSubmit={submit} className="glass flex items-end gap-2 rounded-xl p-2 ring-1 ring-border-strong">
            <input
              ref={picker}
              type="file"
              accept="image/jpeg,image/png,image/webp"
              className="sr-only"
              aria-label={t('inbox.attach')}
              onChange={(e) => setPhoto(e.target.files?.[0] ?? null)}
            />
            <button
              type="button"
              onClick={() => picker.current?.click()}
              aria-label={photo ? t('inbox.attached') : t('inbox.attach')}
              className={`rounded-pill p-3 outline-focus focus-visible:outline-2 ${photo ? 'text-accent' : 'text-fg-muted'}`}
            >
              <Icon name="plus" />
            </button>
            <textarea
              value={body}
              onChange={(e) => setBody(e.target.value)}
              rows={1}
              maxLength={2000}
              aria-label={t('inbox.compose')}
              placeholder={t('inbox.compose')}
              onKeyDown={(e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                  e.preventDefault();
                  e.currentTarget.form?.requestSubmit();
                }
              }}
              className="max-h-32 min-h-12 flex-1 resize-none bg-transparent p-3 text-base text-fg outline-none placeholder:text-fg-subtle"
            />
            <Button type="submit" disabled={send.isPending || (!body.trim() && !photo)}>
              {t('inbox.send')}
            </Button>
          </form>
        )}
      </div>
    </div>
  );
}
