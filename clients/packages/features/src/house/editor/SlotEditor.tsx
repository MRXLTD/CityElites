import { t } from '@collabhub/i18n';
import { Banner, Button, Card, DateField, Icon, ListRow, SegmentedControl, Sheet, TextField } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { slotFields, slotInputs, slotLine, type SlotTime } from '../../format';
import { Problem } from '../../Problem';
import { hoursNotices, usualHours, type OpenPlace, type SetHours, type Week } from '../hours';
import { InstantBook, InstantFor } from '../InstantBook';
import { SwitchCard } from './parts';

export interface SlotDraft {
  day: string;
  at: string;
  /** Any time that day, or at one. */
  any: boolean;
  from: string;
  until: string;
  capacity: number;
  instant_book: boolean;
  instant_status: string | null;
}

export const newSlot = (): SlotDraft => ({ day: '', at: '', any: true, from: '', until: '', capacity: 2, instant_book: false, instant_status: null });

export const slotDraft = (s: SlotTime & { capacity: number; instant_book: boolean; instant_status: string | null }): SlotDraft => ({
  ...slotInputs(s.starts_at, s.any_time),
  any: !!s.any_time,
  from: s.any_from ?? '',
  until: s.any_until ?? '',
  capacity: s.capacity,
  instant_book: s.instant_book,
  instant_status: s.instant_status,
});

/** As the server takes it. */
export const slotMoment = (d: SlotDraft) => slotFields(d.day, d.any ? '' : d.at, d.from, d.until);
/** Its hours, to hold against a place's own. */
export const slotHours = (d: SlotDraft): SetHours => ({ day: d.day, range: d.any && d.from && d.until ? { from: d.from, until: d.until } : null, at: d.any ? undefined : d.at || undefined });
/** As a list shows it. */
export const draftLine = (d: SlotDraft): string => {
  const m = slotMoment(d);
  return slotLine({ ...m, starts_at: m.any_time ? `${m.starts_at}T23:59:00Z` : m.starts_at });
};
export const slotReady = (d: SlotDraft): boolean => !!d.day && (d.any ? !!d.from === !!d.until && (!d.from || d.from !== d.until) : !!d.at) && d.capacity >= 1;

/**
 * One date: the day, any time between two hours or at one, and how many can come
 * (user decision 2026-12-30). "Any time" begins with the opening hours of that day.
 */
export function SlotSheet({ open, initial, places, hours, fixed, held = 0, instant = true, tellHours = true, busy, error, onClose, onSave, onRemove, closed = false, onClosed }: {
  open: boolean;
  initial: SlotDraft;
  places: OpenPlace[];
  hours: Week | undefined;
  /** Somebody is booked or waiting: the day and the time stay. */
  fixed?: boolean;
  held?: number;
  /** Each date has its own Instant Book (not while a new invitation is written: there it is one switch for all). */
  instant?: boolean;
  /** A chosen place with other hours, or closed, is said here; not where the places are on the same page, which say it themselves. */
  tellHours?: boolean;
  busy?: boolean;
  error?: unknown;
  onClose: () => void;
  onSave: (slot: SlotDraft) => void;
  onRemove?: () => void;
  /** A closed date takes no new requests; its bookings stay. */
  closed?: boolean;
  onClosed?: (closed: boolean) => void;
}) {
  const [d, setD] = useState(initial);
  // Hours somebody has typed stay when the day changes.
  const [own, setOwn] = useState(false);
  useEffect(() => {
    if (!open) return;
    setD(initial);
    setOwn(!!initial.from);
  }, [open, initial]);
  const set = (part: Partial<SlotDraft>) => setD((had) => ({ ...had, ...part }));
  const setDay = (day: string) => {
    const usual = usualHours(places, hours, day);
    set({ day, ...(own ? {} : { from: usual?.from ?? '', until: usual?.until ?? '' }) });
  };
  const notices = fixed || !tellHours ? [] : hoursNotices(places, hours, d.day, d.any && d.from && d.until ? { from: d.from, until: d.until } : null, d.any ? undefined : d.at || undefined);
  return (
    <Sheet
      open={open}
      onOpenChange={(o) => !o && onClose()}
      title={t(initial.day ? 'invitations.editDate' : 'builder.addDate')}
      closeLabel={t('common.close')}
      footer={<Button size="lg" className="w-full" disabled={!slotReady(d) || busy} onClick={() => onSave(d)}>{t(initial.day ? 'account.save' : 'builder.addDate')}</Button>}
    >
      <div className="flex flex-col gap-4">
        {error ? <Problem error={error} /> : null}
        {fixed ? <Banner tone="neutral">{t('invitations.dateFixed')}</Banner> : null}
        <DateField label={t('builder.date')} wrong={t('common.dateWrong')} value={d.day} disabled={fixed} onChange={setDay} />
        {fixed ? null : <SegmentedControl block label={t('builder.time')} value={d.any ? 'any' : 'set'} onValueChange={(v) => set({ any: v === 'any' })} options={[{ value: 'any', label: t('common.anyTime') }, { value: 'set', label: t('editor.setTime') }]} />}
        {d.any ? (
          <div className="grid grid-cols-2 gap-3">
            <TextField label={t('editor.from')} icon="time" type="time" value={d.from} disabled={fixed} onChange={(e) => { setOwn(true); set({ from: e.target.value }); }} />
            <TextField label={t('editor.until')} icon="time" type="time" value={d.until} disabled={fixed} onChange={(e) => { setOwn(true); set({ until: e.target.value }); }} />
          </div>
        ) : (
          <TextField label={t('builder.time')} icon="time" type="time" value={d.at} disabled={fixed} onChange={(e) => set({ at: e.target.value })} />
        )}
        {d.any && !fixed ? <p className="-mt-2 px-1 text-sm text-fg-muted">{t('editor.anyHint')}</p> : null}
        {notices.length ? <Banner tone="warning">{notices.map((n) => <span key={n} className="block">{n}</span>)}</Banner> : null}
        <TextField label={t('builder.places')} icon="user" type="number" min={Math.max(1, held)} value={d.capacity ? String(d.capacity) : ''} onChange={(e) => set({ capacity: Number(e.target.value) })} />
        {instant ? (
          <>
            <div className="text-sm font-display"><InstantBook id="instant-date" checked={d.instant_book} onChange={(v) => set({ instant_book: v })} /></div>
            <InstantFor on={d.instant_book} value={d.instant_status} onChange={(v) => set({ instant_status: v })} />
          </>
        ) : null}
        {onClosed ? <SwitchCard id="date-open" title={t('editor.dateOpen')} hint={t('editor.dateOpenHint')} checked={!closed} onChange={(on) => onClosed(!on)} /> : null}
        {onRemove ? <Button variant="quiet" disabled={busy} onClick={onRemove}>{t('invitations.removeDate')}</Button> : null}
      </div>
    </Sheet>
  );
}

/** The dates of a new invitation, one below the other; a tap opens one. */
export function SlotList({ slots, places, hours, onChange }: { slots: SlotDraft[]; places: OpenPlace[]; hours: Week | undefined; onChange: (next: SlotDraft[]) => void }) {
  const [at, setAt] = useState<number | null>(null);
  const [blank] = useState(newSlot);
  return (
    <>
      <Card tone="list" padding="none">
        {slots.map((s, i) => (
          <ListRow key={`${s.day}-${s.at}-${i}`} title={draftLine(s)} tag={<span className="text-sm text-fg-muted">{placesLeft(s.capacity)}</span>} trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />} onClick={() => setAt(i)} />
        ))}
        <button type="button" onClick={() => setAt(slots.length)} className="tap flex min-h-13 w-full items-center gap-3 px-4 text-left text-accent outline-focus -outline-offset-2 focus-visible:outline-2">
          <Icon name="plus" size="sm" />
          {t('builder.addDate')}
        </button>
      </Card>
      <SlotSheet
        open={at !== null}
        initial={(at === null ? undefined : slots[at]) ?? blank}
        places={places}
        hours={hours}
        instant={false}
        tellHours={false}
        onClose={() => setAt(null)}
        onSave={(s) => {
          const next = [...slots];
          next[at ?? slots.length] = s;
          onChange(next.sort((a, b) => (a.day + a.at).localeCompare(b.day + b.at)));
          setAt(null);
        }}
        onRemove={at !== null && slots[at] ? () => { onChange(slots.filter((_, i) => i !== at)); setAt(null); } : undefined}
      />
    </>
  );
}

export const placesLeft = (count: number): string => (count === 1 ? t('editor.placesOne') : t('editor.places', { count }));
