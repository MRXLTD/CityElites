import { t, type MessageKey } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Button, HeaderGlass, Icon, MessageField, Pill, Sheet, Skeleton, cx, useToast, SkeletonBubbles } from '@collabhub/ui';
import { useEffect, useLayoutEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { useIncomingChime } from '../chime';
import { errorMessage } from '../errors';
import { HeldAttachment } from './HeldAttachment';
import { useStaysAtEnd } from './useStaysAtEnd';
import { eventLabel, formatSlot } from '../format';
import { shrink } from '../photo/shrink';
import { BlockSheet } from '../trust/BlockSheet';
import { MoreSheet, ReportSheet } from '../trust/ReportSheet';
import { useStartConversation, useThread, type ThreadMessage, type ThreadMeta } from './queries';

const time = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });
const NEGATIVE = ['declined', 'cancelled', 'no_show', 'expired', 'reschedule_declined'];
/** What still waits for somebody, in orange; the rest is grey (user decision 2026-12-30). */
const WAITING = ['requested', 'waitlisted', 'reschedule_requested', 'terms_proposed', 'terms_updated', 'changes_requested', 'answer_reminder', 'delivery_reminder', 'delivery_overdue', 'arrival_asked', 'disputed'];
const POSITIVE = ['confirmed', 'checked_in', 'completed', 'auto_released', 'rescheduled', 'ratings_revealed'];
/** The pill on an event card when the booking needs this viewer next (as the original chat cards did). */
const ACTION_FOR: Record<string, string[]> = {
  requested: ['accept'],
  reschedule_requested: ['accept_reschedule'],
  confirmed: ['pass', 'check_in'],
  checked_in: ['deliver', 'rate'],
  delivered: ['approve', 'request_changes', 'rate'],
  changes_requested: ['deliver'],
  completed: ['rate'],
  ratings_revealed: [],
};

type Item = { kind: 'message'; at: string; m: ThreadMessage } | { kind: 'event'; at: string; e: ThreadMeta['events'][number] };

/** As wide as the invitation's card above it (user decision 2026-12-30). */
function EventCard({ e, actions, onOpen }: { e: ThreadMeta['events'][number]; actions: string[]; onOpen: () => void }) {
  const tone = NEGATIVE.includes(e.type) ? 'text-negative' : POSITIVE.includes(e.type) ? 'text-positive' : WAITING.includes(e.type) ? 'text-warning' : 'text-fg-muted';
  const needsMe = (ACTION_FOR[e.type] ?? []).some((a) => actions.includes(a));
  return (
    <li className="flex justify-center">
      <button
        type="button"
        onClick={onOpen}
        className="tap flex w-full max-w-xs items-center gap-3 rounded-lg bg-surface px-4 py-3 text-left ring-1 ring-border outline-focus transition-colors transition-base hover:bg-surface-raised active:scale-98 focus-visible:outline-2"
      >
        <span className={cx('ch-tint flex size-9 shrink-0 items-center justify-center rounded-round', tone)}>
          <Icon name={NEGATIVE.includes(e.type) ? 'close' : e.type.startsWith('reschedul') ? 'calendar' : 'check'} size="sm" />
        </span>
        <span className="min-w-0 flex-1">
          <span className="block font-display text-sm text-fg">{eventLabel(e.type)}</span>
          <span className="block truncate text-xs text-fg-muted">{e.starts_at ? formatSlot(e.starts_at, e.any_time) : formatSlot(e.at)}</span>
        </span>
        <Pill tone={needsMe ? 'accent' : 'neutral'}>{t('inbox.viewBooking')}</Pill>
      </button>
    </li>
  );
}

/** The first notice ("Request sent") shows the invitation it is about (user decision 2026-12-23); it opens the booking like the others. */
function InvitationNotice({ e, invitation: i, onOpen }: { e: ThreadMeta['events'][number]; invitation: ThreadMeta['invitation']; onOpen: () => void }) {
  return (
    <li className="flex justify-center">
      <button
        type="button"
        onClick={onOpen}
        className="tap w-full max-w-xs overflow-hidden rounded-lg bg-surface text-left ring-1 ring-border outline-focus transition-colors transition-base hover:bg-surface-raised active:scale-98 focus-visible:outline-2"
      >
        {i.image_url ? <img src={i.image_url} alt="" className="aspect-video w-full object-cover" /> : null}
        <span className="block p-4">
          <span className="ch-caps block text-2xs text-accent">{i.by_brand && e.type !== 'confirmed' ? t('inbox.invitationSent') : eventLabel(e.type)}</span>
          <span className="mt-1 block font-display text-lg leading-tight text-fg">{i.title}</span>
          <span className="mt-1 block text-sm text-fg-muted">{i.starts_at ? formatSlot(i.starts_at, i.any_time) : formatSlot(e.at)}</span>
        </span>
      </button>
    </li>
  );
}

export function Bubble({ m, seen, onUnsend, onEdit, label }: { m: ThreadMessage; seen: boolean; onUnsend: () => void; onEdit: () => void; label?: string }) {
  const mapUrl = m.location ? `https://www.openstreetmap.org/?mlat=${m.location.lat}&mlon=${m.location.lng}#map=16/${m.location.lat}/${m.location.lng}` : null;
  const words = !!(m.body || m.file || mapUrl);
  return (
    <li className={m.mine ? 'flex flex-col items-end' : 'flex flex-col items-start'}>
      {label ? <p className="mb-1 px-1 text-xs font-medium text-fg-muted">{label}</p> : null}
      {/* A picture is the bubble itself, never framed in the accent; words with it have their own below (user decision 2026-12-30). */}
      {m.photo_url ? <img src={m.photo_url} alt={t('inbox.photo')} className={cx('ch-chat-photo rounded-lg ring-1 ring-border', !words ? (m.mine ? 'rounded-br-sm' : 'rounded-bl-sm') : 'mb-1.5')} /> : null}
      {words ? (
      <div
        className={cx(
          'max-w-xs rounded-lg px-4 py-3 text-sm md:max-w-md',
          m.mine ? 'rounded-br-sm bg-action-gradient text-action-fg' : 'rounded-bl-sm bg-surface text-fg ring-1 ring-inset ring-border',
        )}
      >
        {m.file ? (
          <a href={m.file.url} className="mb-1 flex items-center gap-3 rounded-md bg-bg/10 py-1 underline-offset-4 outline-focus hover:underline focus-visible:outline-2" download={m.file.name}>
            <Icon name="link" size="sm" />
            <span className="min-w-0 truncate font-display">{m.file.name}</span>
          </a>
        ) : null}
        {mapUrl ? (
          <a href={mapUrl} target="_blank" rel="noreferrer" className="mb-1 flex items-center gap-3 outline-focus focus-visible:outline-2">
            <span className="flex size-10 items-center justify-center rounded-round bg-bg text-accent">
              <Icon name="pin" />
            </span>
            <span>
              <span className="block font-display">{t('inbox.sharedLocation')}</span>
              <span className="block text-xs underline">{t('inbox.openMap')}</span>
            </span>
          </a>
        ) : null}
        {m.body ? <p className="whitespace-pre-wrap break-words">{m.body}</p> : null}
      </div>
      ) : null}
      <p className="mt-1 flex items-center gap-2 text-xs text-fg-muted">
        {time.format(new Date(m.created_at))}
        {m.edited ? <span>{t('inbox.edited')}</span> : null}
        {m.mine && seen ? <span>{t('inbox.seen')}</span> : null}
        {m.mine && m.changeable && m.body ? (
          <button type="button" onClick={onEdit} className="underline outline-focus focus-visible:outline-2">
            {t('inbox.edit')}
          </button>
        ) : null}
        {m.mine && m.changeable ? (
          <button type="button" onClick={onUnsend} className="underline outline-focus focus-visible:outline-2">
            {t('inbox.unsend')}
          </button>
        ) : null}
      </p>
    </li>
  );
}

export function ThreadScreen({ code, onBack, onOpenBooking, onOpenProfile, onBlocked, onOpenOther }: { code: string; onBack: () => void; onOpenBooking: () => void; onOpenProfile?: (username: string) => void; onBlocked: () => void; /** Another booking with them, to cancel before blocking. */ onOpenOther: (code: string) => void }) {
  const { askNow, meta, messages, error, send, unsend, edit, older, hasOlder } = useThread(code);
  useIncomingChime(code, meta ? messages : undefined);
  const toast = useToast();
  const begin = useStartConversation(code, askNow);
  const [body, setBody] = useState('');
  const [photo, setPhoto] = useState<File | null>(null);
  const [file, setFile] = useState<File | null>(null);
  const [place, setPlace] = useState<{ lat: number; lng: number } | null>(null);
  const [menu, setMenu] = useState(false);
  const [trust, setTrust] = useState<'more' | 'report' | 'block' | null>(null);
  const [editing, setEditing] = useState<ThreadMessage | null>(null);
  const end = useRef<HTMLDivElement>(null);
  useStaysAtEnd(end);
  const scroller = useRef<HTMLDivElement>(null);
  const start = useRef<HTMLDivElement>(null);
  const photoPicker = useRef<HTMLInputElement>(null);
  const camera = useRef<HTMLInputElement>(null);
  const filePicker = useRef<HTMLInputElement>(null);
  const lastId = messages[messages.length - 1]?.id;
  const firstId = messages[0]?.id;

  const items = useMemo<Item[]>(() => {
    const list: Item[] = [
      ...messages.map((m) => ({ kind: 'message' as const, at: m.created_at, m })),
      // What happened before the oldest message shown comes with the messages around it.
      ...(meta?.events ?? []).filter((e) => !hasOlder || !messages[0] || new Date(e.at) >= new Date(messages[0].created_at)).map((e) => ({ kind: 'event' as const, at: e.at, e })),
    ];
    return list.sort((a, b) => new Date(a.at).getTime() - new Date(b.at).getTime());
  }, [messages, meta?.events, hasOlder]);

  useEffect(() => {
    end.current?.scrollIntoView({ block: 'end' });
  }, [lastId, meta?.events?.length]);

  // Scrolling up brings older messages by itself (user decision 2026-12-25), and
  // what was being read stays where it is: the page grows above it.
  const height = useRef(0);
  const loadOlder = older.mutate;
  const loading = older.isPending;
  const failed = older.isError;
  useEffect(() => {
    const box = scroller.current;
    const mark = start.current;
    if (!box || !mark || !hasOlder || loading || failed) return;
    const watch = new IntersectionObserver(
      ([entry]) => {
        if (!entry?.isIntersecting) return;
        height.current = box.scrollHeight;
        loadOlder();
      },
      { root: box, rootMargin: '400px 0px 0px' },
    );
    watch.observe(mark);
    return () => watch.disconnect();
  }, [hasOlder, loading, failed, loadOlder, firstId]);
  useLayoutEffect(() => {
    const box = scroller.current;
    if (box && height.current) box.scrollTop += box.scrollHeight - height.current;
    height.current = 0;
  }, [firstId]);

  const reset = () => {
    setBody('');
    setPhoto(null);
    setFile(null);
    setPlace(null);
    setEditing(null);
    if (photoPicker.current) photoPicker.current.value = '';
    if (camera.current) camera.current.value = '';
    if (filePicker.current) filePicker.current.value = '';
  };

  /** Made smaller on the phone: its camera takes pictures larger than a chat needs. */
  const attach = async (picked?: File) => {
    if (!picked) return;
    const small = await shrink(picked);
    setPhoto(small);
    setFile(null);
    setPlace(null);
  };

  const attached = photo ? photo.name : file ? file.name : place ? t('inbox.sharedLocation') : null;
  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (send.isPending || edit.isPending) return;
    if (editing) {
      if (body.trim()) edit.mutate({ id: editing.id, body: body.trim() }, { onSuccess: reset, onError: (er) => toast.show(errorMessage(er), 'error') });
      return;
    }
    if (!body.trim() && !attached) return;
    send.mutate({ body, photo, file, location: place ?? undefined }, { onSuccess: reset });
  };

  const shareLocation = () => {
    setMenu(false);
    if (!('geolocation' in navigator)) return toast.show(t('inbox.locationFailed'), 'error');
    toast.show(t('inbox.locating'), 'info');
    navigator.geolocation.getCurrentPosition(
      (p) => {
        // Held like every attachment, until it is sent (user decision 2026-12-30).
        setPhoto(null);
        setFile(null);
        setPlace({ lat: p.coords.latitude, lng: p.coords.longitude });
      },
      () => toast.show(t('inbox.locationFailed'), 'error'),
      { timeout: 10000 },
    );
  };


  return (
    // Full width (the bar and the scroll area reach the edges), content kept to the column;
    // exactly one screen tall from tablets up (cancels the shell's bottom padding).
    <div className="flex thread-height flex-col md:-mb-10 md:h-dvh">
      {/* `anchor` off: the browser's own correction would add to ours. */}
      <div ref={scroller} className="scroll-still flex-1 overflow-y-auto">
        <header className="sticky top-0 z-10 px-3 pb-3 pt-safe">
          <HeaderGlass />
          <div className="mx-auto flex h-16 w-full max-w-6xl items-center gap-3 pt-3">
            <button type="button" onClick={onBack} aria-label={t('inbox.back')} className="tap flex size-12 shrink-0 items-center justify-center rounded-round text-accent outline-focus focus-visible:outline-2">
              <Icon name="back" size="lg" />
            </button>
            {meta ? (
              <>
                {/* Their name and photo open their profile. */}
                <button
                  type="button"
                  disabled={!onOpenProfile || !meta.other.username}
                  onClick={() => meta.other.username && onOpenProfile?.(meta.other.username)}
                  aria-label={t('inbox.openProfile', { name: meta.other.name })}
                  className="tap flex min-w-0 flex-1 items-center gap-3 rounded-lg text-left outline-focus active:opacity-70 focus-visible:outline-2 disabled:cursor-default"
                >
                  <Avatar size="sm" name={meta.other.name} src={meta.other.image_url ?? undefined} elite={meta.other.elite} />
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-display text-base leading-tight md:text-lg">{meta.other.name}</span>
                    <span className="block truncate text-sm text-fg-muted">{meta.title}</span>
                  </span>
                </button>
                <span className="md:hidden">
                  <BarButton icon="calendar" label={t('inbox.openBooking')} onClick={onOpenBooking} />
                </span>
                <span className="hidden md:block">
                  <Button size="bar" variant="secondary" onClick={onOpenBooking}>
                    {t('inbox.openBooking')}
                  </Button>
                </span>
                {meta.other.username ? <BarButton icon="more" label={t('report.more')} onClick={() => setTrust('more')} /> : null}
              </>
            ) : (
              <Skeleton className="h-9 flex-1 rounded-pill" />
            )}
          </div>
        </header>

        <div className="mx-auto w-full max-w-6xl px-4 py-4 md:px-6">
        {error && !meta ? <Banner>{t('inbox.loadError')}</Banner> : null}
        {!meta && !error ? <SkeletonBubbles /> : null}
        <div ref={start} aria-hidden="true" />
        {loading ? <div className="mb-3"><SkeletonBubbles count={2} /></div> : null}
        {failed ? (
          <div className="mb-3 flex justify-center">
            <Button size="sm" variant="secondary" onClick={() => loadOlder()}>{t('inbox.olderAgain')}</Button>
          </div>
        ) : null}
        <ul className="flex flex-col gap-3" aria-live="polite">
          {items.map((it) => {
            return it.kind === 'message' ? (
              <Bubble
                key={`m${it.m.id}`}
                m={it.m}
                seen={(meta?.other_read_up_to ?? 0) >= it.m.id}
                // Who wrote it, above every message received (user decision 2026-12-30).
                label={it.m.author ?? (it.m.mine ? undefined : meta?.other.name.split(' ')[0])}
                onUnsend={() => unsend.mutate(it.m.id)}
                onEdit={() => {
                  setEditing(it.m);
                  setBody(it.m.body ?? '');
                }}
              />
            ) : it.e === meta?.events[0] && meta?.invitation ? (
              <InvitationNotice key={`e${it.e.type}${it.at}`} e={it.e} invitation={meta.invitation} onOpen={onOpenBooking} />
            ) : (
              <EventCard key={`e${it.e.type}${it.at}`} e={it.e} actions={meta?.available_actions ?? []} onOpen={onOpenBooking} />
            );
          })}
        </ul>
        <div ref={end} />
        </div>
      </div>

      <div className="mx-auto w-full max-w-6xl px-3 pb-4 md:px-4">
        {send.isError ? <Banner className="mb-2">{errorMessage(send.error)}</Banner> : null}
        {editing ? (
          <div className="mb-2 flex items-center justify-between gap-3 rounded-md bg-accent-soft px-4 py-2 text-sm text-accent">
            <span>{t('inbox.editing')}</span>
            <button type="button" onClick={reset} className="underline outline-focus focus-visible:outline-2">{t('inbox.cancelEdit')}</button>
          </div>
        ) : null}
        {attached && !editing ? (
          <HeldAttachment className="mb-2" file={photo ?? file} name={attached} onRemove={() => { setPhoto(null); setFile(null); setPlace(null); }} />
        ) : null}
        {meta && !meta.can_send ? (
          // A quiet centred line, well clear of the tab bar (user decision 2026-12-18).
          <div className="flex flex-col items-center gap-3 px-6 pt-2 pb-6 text-center text-sm text-fg-muted">
            <p>{t(`inbox.lock.${meta.lock_reason ?? 'closed'}` as MessageKey)}</p>
            {/* Only the brand begins (user decision 2026-12-18). */}
            {meta.available_actions.includes('start_conversation') ? (
              <Button variant="secondary" disabled={begin.isPending} onClick={() => begin.mutate(undefined, { onError: (e) => toast.show(errorMessage(e), 'error') })}>
                <Icon name="chat" size="sm" />
                {t('inbox.start')}
              </Button>
            ) : null}
          </div>
        ) : meta ? (
          <form onSubmit={submit} className="glass flex items-end gap-2 rounded-xl p-1.5 shadow-md ring-1 ring-border">
            <input ref={photoPicker} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" aria-label={t('inbox.attachPhoto')} onChange={(e) => void attach(e.target.files?.[0])} />
            <input ref={camera} type="file" accept="image/*" capture="environment" className="sr-only" tabIndex={-1} aria-label={t('inbox.attachCamera')} onChange={(e) => void attach(e.target.files?.[0])} />
            <input ref={filePicker} type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip" className="sr-only" aria-label={t('inbox.attachFile')} onChange={(e) => { setFile(e.target.files?.[0] ?? null); setPhoto(null); setPlace(null); }} />
            {!editing ? (
              <button
                type="button"
                onClick={() => setMenu(true)}
                aria-label={t('inbox.attach')}
                className={cx('tap flex size-11 shrink-0 items-center justify-center rounded-round bg-surface-raised outline-focus active:scale-95 focus-visible:outline-2', attached ? 'text-accent' : 'text-fg')}
              >
                <Icon name="plus" />
              </button>
            ) : null}
            <MessageField label={t('inbox.compose')} value={body} onChange={setBody} maxLength={2000} />
            <button
              type="submit"
              aria-label={editing ? t('inbox.saveEdit') : t('inbox.send')}
              disabled={send.isPending || edit.isPending || (!body.trim() && !attached)}
              className="tap flex size-11 shrink-0 items-center justify-center rounded-round bg-action-gradient text-action-fg outline-focus active:scale-95 focus-visible:outline-2 disabled:opacity-40"
            >
              <Icon name={editing ? 'check' : 'send'} />
            </button>
          </form>
        ) : null}
      </div>

      {meta?.other.username ? (
        <>
          <MoreSheet
            open={trust === 'more'}
            onOpenChange={(on) => setTrust(on ? 'more' : null)}
            name={meta.other.name}
            report={{ label: t('report.conversation'), onClick: () => setTrust('report') }}
            block={() => setTrust('block')}
          />
          <ReportSheet open={trust === 'report'} onOpenChange={(on) => setTrust(on ? 'report' : null)} subject={{ kind: 'conversation', code }} title={t('report.conversation')} name={meta.other.name} />
          <BlockSheet open={trust === 'block'} onOpenChange={(on) => setTrust(on ? 'block' : null)} username={meta.other.username} name={meta.other.name} onBlocked={onBlocked} onOpenBooking={onOpenOther} />
        </>
      ) : null}

      <Sheet open={menu} onOpenChange={setMenu} title={t('inbox.attach')} closeLabel={t('common.close')}>
        <div className="grid grid-cols-3 gap-3 pointer-coarse:grid-cols-2">
          {(
            [
              ['camera', t('inbox.attachCamera'), () => { setMenu(false); camera.current?.click(); }],
              ['image', t('inbox.attachPhoto'), () => { setMenu(false); photoPicker.current?.click(); }],
              ['link', t('inbox.attachFile'), () => { setMenu(false); filePicker.current?.click(); }],
              ['pin', t('inbox.attachLocation'), shareLocation],
            ] as const
          ).map(([icon, label, go]) => (
            <button key={label} type="button" onClick={go} className={cx(icon === 'camera' ? 'hidden pointer-coarse:flex' : 'flex', 'tap flex-col items-center gap-2 rounded-lg bg-surface py-5 ring-1 ring-border outline-focus active:scale-95 focus-visible:outline-2')}>
              <span className="flex size-12 items-center justify-center rounded-round bg-action-gradient text-action-fg">
                <Icon name={icon} />
              </span>
              <span className="ch-caps text-2xs">{label}</span>
            </button>
          ))}
        </div>
      </Sheet>
    </div>
  );
}
