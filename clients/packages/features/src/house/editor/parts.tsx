import { t } from '@collabhub/i18n';
import { Avatar, Banner, Card, Checkbox, Icon, ListRow, Skeleton, Stepper, Switch, TextField, cx } from '@collabhub/ui';
import { useEffect, useState, type ReactNode } from 'react';
import { LanguagePicker } from '../../account/LanguagePicker';
import { errorMessage } from '../../errors';
import { Chips } from '../Chips';
import { placesNotices, type SetHours, type Week } from '../hours';
import { togglePlace, type Places } from '../PlacePicker';
import { useLocationSearch, useReach, type Options, type ReachDraft } from '../queries';

/** A titled part of the editor. */
export function Part({ title, small, hint, children }: { title: string; /** As the caption of fields, not a heading. */ small?: boolean; hint?: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-3">
      <h2 className={small ? 'ch-caps px-1 text-xs text-fg-muted' : 'font-display text-2xl ch-head tracking-tight'}>{title}</h2>
      {children}
      {hint ? <p className="px-1 text-sm text-fg-muted">{hint}</p> : null}
    </section>
  );
}

/** A yes or no with what it means below it. */
export function SwitchCard({ id, title, hint, checked, onChange, children }: { id: string; title: string; hint?: string; checked: boolean; onChange: (on: boolean) => void; children?: ReactNode }) {
  return (
    <Card padding="none" className="flex flex-col gap-3 px-4 py-3.5">
      <div className="flex items-center justify-between gap-4">
        <label htmlFor={id} className="min-w-0">
          <span className="block">{title}</span>
          {hint ? <span className="block text-sm text-fg-muted">{hint}</span> : null}
        </label>
        <Switch id={id} checked={checked} onCheckedChange={onChange} label={title} />
      </div>
      {children}
    </Card>
  );
}

/** Any, or the languages the content may be in. */
export function ContentLanguages({ languages, chosen, onChange }: { languages: Options['languages']; chosen: string[]; onChange: (codes: string[]) => void }) {
  return (
    <div className="flex flex-wrap items-center gap-2">
      <button type="button" aria-pressed={chosen.length === 0} onClick={() => onChange([])} className="ch-caps ch-chip h-9 rounded-pill px-3.5 text-xs outline-focus focus-visible:outline-2">{t('editor.anyLanguage')}</button>
      <LanguagePicker languages={languages} chosen={chosen} max={10} onChange={onChange} />
    </div>
  );
}

/** How long there is for the content: 7 days unless the brand says otherwise, or no deadline at all. */
export function Deadline({ days, limits, onChange }: { days: number; limits: Options['deliver_days']; onChange: (days: number) => void }) {
  const usual = [limits.standard, 14];
  const [custom, setCustom] = useState(days !== 0 && !usual.includes(days));
  const chosen = custom ? 'custom' : String(days);
  return (
    <div className="flex flex-col gap-3">
      <Chips
        items={[...usual.map((n) => ({ value: String(n), label: t('builder.days', { count: n }) })), { value: 'custom', label: t('editor.custom') }, { value: '0', label: t('editor.flexible') }]}
        selected={[chosen]}
        onToggle={(v) => {
          setCustom(v === 'custom');
          onChange(v === 'custom' ? (usual.includes(days) || days === 0 ? 21 : days) : Number(v));
        }}
      />
      {custom ? (
        <div className="flex items-center justify-between gap-4 rounded-lg bg-surface px-4 py-2.5 ring-1 ring-border">
          <span>{t('editor.daysAfter')}</span>
          <Stepper label={t('editor.daysAfter')} value={days} min={limits.min} max={limits.max} onChange={onChange} more={t('editor.moreDays')} less={t('editor.fewerDays')} />
        </div>
      ) : null}
      <p className="px-1 text-sm text-fg-muted">{t(days === 0 ? 'editor.flexibleHint' : 'editor.deadlineHint')}</p>
    </div>
  );
}

export type OwnPlace = { place_id: string | null; label: string };

/** Where it takes place: the brand's locations, ticked, or an address for this invitation alone (user decision 2026-12-30). */
export function WherePicker({ locations, hours, dates = [], value, own, remote, pickup, onChange, onOwn }: { /** Cities, no addresses: nobody goes anywhere, only a gift is collected at one. */ remote?: boolean; pickup?: boolean; locations: Options['locations']; /** The brand's usual week. */ hours?: Week; /** What is set for each date: a place with other hours, or closed, is said right below. */ dates?: SetHours[]; value: Places; own: OwnPlace | null; onChange: (next: Places) => void; onOwn: (place: OwnPlace | null) => void }) {
  const ids = locations.map((l) => l.id);
  const cities = remote && !pickup;
  const notices = own || remote ? [] : placesNotices(locations.filter((l) => value.all || value.ids.includes(l.id)), hours, dates);
  const [searching, setSearching] = useState(false);
  const [query, setQuery] = useState('');
  const [q, setQ] = useState('');
  const results = useLocationSearch(searching ? q : '');
  // Waits for typing to pause: the search is a metered API.
  useEffect(() => {
    const id = setTimeout(() => setQ(query), 400);
    return () => clearTimeout(id);
  }, [query]);
  const tick = (id: number) => {
    if (own) {
      onOwn(null);
      return onChange(togglePlace(ids, { all: false, ids: [] }, id));
    }
    onChange(togglePlace(ids, value, id));
  };
  return (
    <div className="flex flex-col gap-3">
      <Card tone="list" padding="none">
        {(remote && pickup ? [] : locations).map((l) => (
          <div key={l.id} className="flex items-center gap-3 py-1 pr-2 pl-4">
            <Icon name="pin" size="sm" className="shrink-0 text-accent" />
            <span className="min-w-0 flex-1">{l.label}</span>
            <Checkbox label={l.label} checked={!own && (value.all || value.ids.includes(l.id))} onCheckedChange={() => tick(l.id)} />
          </div>
        ))}
        {own ? (
          <div className="flex items-center gap-3 py-1 pr-2 pl-4">
            <Icon name="pin" size="sm" className="shrink-0 text-accent" />
            <span className="min-w-0 flex-1">
              <span className="block">{own.label}</span>
              <span className="block text-sm text-fg-muted">{t('editor.onlyHere')}</span>
            </span>
            <Checkbox label={own.label} checked onCheckedChange={() => onOwn(null)} />
          </div>
        ) : null}
        {cities ? null : <button type="button" aria-expanded={searching} onClick={() => setSearching((s) => !s)} className="tap flex min-h-13 w-full items-center gap-3 px-4 text-left text-accent outline-focus -outline-offset-2 focus-visible:outline-2">
          <Icon name="search" size="sm" />
          {t(remote ? 'editor.pickupAddress' : 'editor.anotherAddress')}
        </button>}
      </Card>
      {cities ? <p className="px-1 text-sm text-fg-muted">{t('editor.remoteHint')}</p> : null}
      {notices.length ? <Banner tone="warning">{notices.map((n) => <span key={n} className="block">{n}</span>)}</Banner> : null}
      {searching ? (
        <>
          <TextField label={t('locations.search')} hideLabel icon="search" type="search" autoComplete="off" placeholder={t('locations.search')} value={query} onChange={(e) => setQuery(e.target.value)} />
          {q.trim().length < 3 ? null : results.isFetching ? <Skeleton className="h-24 rounded-lg" /> : results.isError ? <Banner>{errorMessage(results.error)}</Banner> : results.data?.data.length ? (
            <Card tone="list" padding="none">
              {results.data.data.map((r) => (
                <ListRow
                  key={r.place_id}
                  title={r.label}
                  subtitle={r.city ?? undefined}
                  leading={<Icon name="plus" size="sm" className="text-accent" />}
                  onClick={() => {
                    onOwn({ place_id: r.place_id, label: r.label });
                    setSearching(false);
                    setQuery('');
                  }}
                />
              ))}
            </Card>
          ) : <p className="px-1 text-sm text-fg-muted">{t('locations.noResults')}</p>}
        </>
      ) : null}
    </div>
  );
}

/** Fewer than this stands out. */
const FEW = 10;

/** How many members fit what is chosen, and the one change that would make it the most (user decision 2026-12-30). */
export function ReachCard({ draft }: { draft: ReachDraft }) {
  const { data } = useReach(draft);
  if (!data) return <Skeleton className="h-24 rounded-lg" />;
  return (
    <div className={cx('flex flex-col gap-1.5 rounded-lg bg-surface p-4 ring-1', data.count < FEW ? 'ring-warning' : 'ring-border')}>
      <div className="flex items-center gap-3">
        {data.faces.length ? (
          <span className="flex -space-x-3">
            {data.faces.map((f) => <Avatar key={f.name + (f.image_url ?? '')} size="chat" name={f.name} src={f.image_url ?? undefined} className="ring-2 ring-surface" />)}
          </span>
        ) : null}
        <p aria-live="polite" className="font-display text-lg">{fits(data.count)}</p>
      </div>
      {data.best ? <p className="text-sm text-fg-muted">{data.count < FEW ? t('editor.few', { hint: data.best.words }) : data.best.words}</p> : null}
    </div>
  );
}

export const fits = (count: number): string => (count === 1 ? t('editor.fitsOne') : t('editor.fits', { count }));
