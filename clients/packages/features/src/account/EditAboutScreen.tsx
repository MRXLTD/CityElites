import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, ListRow, PageHeader, Sheet, Switch, TextArea, TextField, useToast, SkeletonForm } from '@collabhub/ui';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ApiFailure } from '../api';
import { errorMessage, fieldError } from '../errors';
import { aboutIcon } from '../profile/about';
import { useAbout, useSaveAbout, type About } from './aboutQueries';
import { SaveButton } from './Block';
import { CountedText } from './CountedText';
import { useBlock } from './useBlock';

type Day = { day: number; opens: string | null; closes: string | null };
type Link = { name: string; url: string };
/** What the sheet is about. A new one begins with the choice. */
type Editing = { kind: 'question'; key?: string } | { kind: 'detail'; key?: string } | { kind: 'hours' } | { kind: 'links' };

const DAYS = [1, 2, 3, 4, 5, 6, 7] as const;
const NAMES = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
const dayName = (day: number) => t(`about.days.${NAMES[day - 1] ?? 'mon'}`);

function Section({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-3">
      <div className="flex flex-col gap-1 px-1">
        <h2 className="font-display text-xl ch-head tracking-tight">{title}</h2>
        {hint ? <p className="text-sm text-fg-muted">{hint}</p> : null}
      </div>
      {children}
    </section>
  );
}

/**
 * Your profile → About (user decision 2026-12-26): up to three of ten
 * questions, what is good to know, and a few words of one's own. Everything is
 * optional; what is empty is never shown.
 */
export function EditAboutScreen({ onBack }: { onBack: () => void }) {
  const query = useAbout();
  const [editing, setEditing] = useState<Editing | null>(null);
  const [round, setRound] = useState(0);
  const a = query.data;
  const edit = (e: Editing) => { setRound((n) => n + 1); setEditing(e); };
  const row = (key: string, label: string, value: string, onClick: () => void) => (
    <ListRow key={key} title={label} subtitle={value} leading={<Icon name={aboutIcon(key)} size="sm" className="text-accent" />} trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />} onClick={onClick} />
  );

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('account.title')} title={t('profile.about')} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col gap-10 px-5 md:px-8">
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {query.isPending ? <SkeletonForm left={[2]} right={[3]} /> : null}
        {a ? (
          <>
            <Section title={t('about.words')} hint={t('about.wordsHint', { max: a.max_answers, letters: a.max_answer })}>
              {a.answers.length ? (
                <ul className="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
                  {a.answers.map((x) => (
                    <li key={x.key}>
                      <button type="button" onClick={() => edit({ kind: 'question', key: x.key })} className="tap flex size-full flex-col gap-2 rounded-lg bg-surface p-5 text-left ring-1 ring-border outline-focus focus-visible:outline-2">
                        <span className="flex w-full items-center justify-between gap-3">
                          <span className="ch-caps text-2xs text-fg-muted">{x.question}</span>
                          <Icon name="pencil" size="sm" className="shrink-0 text-fg-muted" />
                        </span>
                        <span className="font-display text-lg leading-snug break-words">{x.answer}</span>
                      </button>
                    </li>
                  ))}
                </ul>
              ) : null}
              {a.answers.length < a.max_answers ? (
                <Button variant="secondary" className="self-start" onClick={() => edit({ kind: 'question' })}><Icon name="plus" size="sm" />{t('about.choose')}</Button>
              ) : null}
            </Section>

            <Section title={t('profile.goodToKnow')}>
              {a.details.length || a.hours || a.links.length ? (
                <Card tone="list" padding="none">
                  {a.hours ? row('hours', t('profile.hours'), a.hours.filter((h) => h.opens).map((h) => dayName(h.day)).join(', '), () => edit({ kind: 'hours' })) : null}
                  {a.details.map((d) => row(d.key, d.label, d.value, () => edit({ kind: 'detail', key: d.key })))}
                  {a.links.length ? row('links', t('profile.links'), a.links.map((l) => l.name ?? l.url.replace(/^https?:\/\//, '')).join(', '), () => edit({ kind: 'links' })) : null}
                </Card>
              ) : null}
              <Button variant="secondary" className="self-start" onClick={() => edit({ kind: 'detail' })}><Icon name="plus" size="sm" />{t('about.add')}</Button>
            </Section>

            <Section title={t(a.has_hours ? 'profile.moreUs' : 'profile.moreMe')}>
              <MoreForm about={a} />
            </Section>
          </>
        ) : null}
      </div>
      {a ? <EditSheet key={round} about={a} editing={editing} onChange={setEditing} onClose={() => setEditing(null)} /> : null}
    </div>
  );
}

function MoreForm({ about }: { about: About }) {
  const save = useSaveAbout();
  const block = useBlock({ more: about.more ?? '' }, ({ more }) => save.mutateAsync({ more: more.trim() || null }));
  return (
    <form className="flex flex-col gap-4" onSubmit={(e) => { e.preventDefault(); block.submit(); }}>
      <CountedText label={t('about.more')} hint={t('about.moreHint')} value={block.draft.more} onChange={(more) => block.set({ more })} max={about.max_more} rows={5} error={block.error ? errorMessage(block.error) : undefined} />
      <SaveButton block={block} />
    </form>
  );
}

function EditSheet({ about, editing, onChange, onClose }: { about: About; editing: Editing | null; onChange: (e: Editing) => void; onClose: () => void }) {
  const title = !editing ? '' : editing.kind === 'hours' ? t('profile.hours') : editing.kind === 'links' ? t('profile.links')
    : editing.kind === 'question' ? (about.questions.find((q) => q.key === editing.key)?.question ?? t('about.choose')) : (about.choices.find((c) => c.key === editing.key)?.label ?? t('about.add'));
  return (
    <Sheet open={editing !== null} onOpenChange={(on) => !on && onClose()} title={title} closeLabel={t('common.close')}>
      {!editing ? null
        : editing.kind === 'hours' ? <HoursForm about={about} onDone={onClose} />
          : editing.kind === 'links' ? <LinksForm about={about} onDone={onClose} />
            : editing.key ? <TextForm key={editing.key} about={about} kind={editing.kind} id={editing.key} onDone={onClose} />
              : editing.kind === 'question' ? (
                <Card tone="list" padding="none">
                  {about.questions.map((q) => {
                    const used = about.answers.some((x) => x.key === q.key);
                    return <ListRow key={q.key} title={q.question} className={used ? 'opacity-50' : undefined} trailing={<Icon name={used ? 'check' : 'chevron'} size="sm" className="text-fg-muted" />} onClick={used ? undefined : () => onChange({ kind: 'question', key: q.key })} />;
                  })}
                </Card>
              ) : (
                <Card tone="list" padding="none">
                  {about.has_hours && !about.hours ? <Choice icon="hours" label={t('profile.hours')} onClick={() => onChange({ kind: 'hours' })} /> : null}
                  {about.choices.filter((c) => !about.details.some((d) => d.key === c.key)).map((c) => <Choice key={c.key} icon={c.key} label={c.label} onClick={() => onChange({ kind: 'detail', key: c.key })} />)}
                  {about.links.length ? null : <Choice icon="links" label={t('profile.links')} onClick={() => onChange({ kind: 'links' })} />}
                </Card>
              )}
    </Sheet>
  );
}

function Choice({ icon, label, onClick }: { icon: string; label: string; onClick: () => void }) {
  return <ListRow title={label} leading={<Icon name={aboutIcon(icon)} size="sm" className="text-accent" />} trailing={<Icon name="plus" size="sm" className="text-fg-muted" />} onClick={onClick} />;
}

/** Saving and removing are the same everywhere in the sheet. */
function Form({ onSave, onRemove, ready = true, busy, error, children }: { onSave: () => void; onRemove?: () => void; ready?: boolean; busy: boolean; error?: string; children: ReactNode }) {
  return (
    <form className="flex flex-col gap-5" onSubmit={(e: FormEvent) => { e.preventDefault(); if (ready && !busy) onSave(); }}>
      {children}
      {error ? <Banner>{error}</Banner> : null}
      <Button type="submit" size="lg" disabled={!ready || busy}>{t('account.save')}</Button>
      {onRemove ? <button type="button" disabled={busy} onClick={onRemove} className="tap self-center py-1 text-sm text-negative underline-offset-4 outline-focus hover:underline focus-visible:outline-2">{t('about.remove')}</button> : null}
    </form>
  );
}

function useSave(onDone: () => void) {
  const save = useSaveAbout();
  const toast = useToast();
  return { ...save, send: (body: Parameters<typeof save.mutate>[0]) => save.mutate(body, { onSuccess: () => { onDone(); toast.show(t('account.saved')); } }) };
}

/** One answer, or one fact. */
function TextForm({ about, kind, id, onDone }: { about: About; kind: 'question' | 'detail'; id: string; onDone: () => void }) {
  const question = kind === 'question';
  const before = question ? about.answers.find((x) => x.key === id)?.answer : about.details.find((x) => x.key === id)?.value;
  const [text, setText] = useState(before ?? '');
  const save = useSave(onDone);
  const max = question ? about.max_answer : about.max_detail;
  const put = (value: string) => {
    if (question) {
      const all = about.answers.map(({ key, answer }) => ({ key, answer }));
      const next = before === undefined ? [...all, { key: id, answer: value }] : all.map((x) => (x.key === id ? { key: id, answer: value } : x));
      save.send({ answers: next.filter((x) => x.answer !== '') });
    } else {
      save.send({ details: [...about.details.filter((x) => x.key !== id).map(({ key, value: v }) => ({ key, value: v })), ...(value ? [{ key: id, value }] : [])] });
    }
  };
  return (
    <Form ready={text.trim() !== ''} busy={save.isPending} error={save.error ? errorMessage(save.error) : undefined} onSave={() => put(text.trim())} onRemove={before === undefined ? undefined : () => put('')}>
      <TextArea label={t(question ? 'about.answer' : 'about.detail')} rows={question ? 4 : 2} maxLength={max} value={text} onChange={(e) => setText(e.target.value.replace(/\n/g, ' '))} hint={[question ? '' : t('about.example', { text: about.choices.find((c) => c.key === id)?.example ?? '' }), `${text.length} / ${max}`].filter(Boolean).join(' · ')} />
    </Form>
  );
}

/** Seven days, each open or closed; the first one's hours can be used for all. */
function HoursForm({ about, onDone }: { about: About; onDone: () => void }) {
  const [week, setWeek] = useState<Day[]>(() => DAYS.map((day) => about.hours?.find((h) => h.day === day) ?? { day, opens: null, closes: null }));
  const save = useSave(onDone);
  const set = (day: number, part: Partial<Day>) => setWeek((w) => w.map((h) => (h.day === day ? { ...h, ...part } : h)));
  const first = week.find((h) => h.opens && h.closes);
  const ready = first !== undefined && week.every((h) => (h.opens === null) === (h.closes === null) && h.opens !== '' && h.closes !== '');
  return (
    <Form ready={ready} busy={save.isPending} error={save.error ? errorMessage(save.error) : undefined} onSave={() => save.send({ hours: week })} onRemove={about.hours ? () => save.send({ hours: null }) : undefined}>
      <ul className="flex flex-col gap-2">
        {week.map((h) => {
          const name = dayName(h.day);
          return (
            <li key={h.day} className="flex min-h-12 items-center gap-3">
              <Switch label={name} checked={h.opens !== null} onCheckedChange={(on) => set(h.day, on ? { opens: first?.opens ?? '12:00', closes: first?.closes ?? '22:00' } : { opens: null, closes: null })} />
              <span className="min-w-0 flex-1"><span aria-hidden="true" className="md:hidden">{name.slice(0, 3)}</span><span className="max-md:sr-only">{name}</span></span>
              {h.opens === null ? <span className="text-fg-muted">{t('about.closed')}</span> : (
                <span className="ch-times flex items-center gap-2">
                  <TextField type="time" hideLabel label={t('about.opens', { day: name })} value={h.opens} onChange={(e) => set(h.day, { opens: e.target.value })} />
                  <TextField type="time" hideLabel label={t('about.closes', { day: name })} value={h.closes ?? ''} onChange={(e) => set(h.day, { closes: e.target.value })} />
                </span>
              )}
            </li>
          );
        })}
      </ul>
      {first ? <Button variant="secondary" className="self-start" onClick={() => setWeek((w) => w.map((h) => ({ ...h, opens: first.opens, closes: first.closes })))}>{t('about.everyDay', { opens: first.opens ?? '', closes: first.closes ?? '' })}</Button> : null}
    </Form>
  );
}

function LinksForm({ about, onDone }: { about: About; onDone: () => void }) {
  const [links, setLinks] = useState<Link[]>(() => (about.links.length ? about.links.map((l) => ({ name: l.name ?? '', url: l.url })) : [{ name: '', url: '' }]));
  const save = useSave(onDone);
  const set = (i: number, part: Partial<Link>) => setLinks((all) => all.map((l, j) => (j === i ? { ...l, ...part } : l)));
  const filled = links.filter((l) => l.url.trim() !== '');
  const wrong = (i: number) => (save.error instanceof ApiFailure ? fieldError(save.error, `links.${i}.url`) : undefined);
  const general = save.error && !links.some((_, i) => wrong(i)) ? errorMessage(save.error) : undefined;
  return (
    <Form ready={filled.length > 0} busy={save.isPending} error={general} onSave={() => { setLinks(filled); save.send({ links: filled.map((l) => ({ name: l.name.trim() || null, url: l.url.trim() })) }); }} onRemove={about.links.length ? () => save.send({ links: [] }) : undefined}>
      {links.map((l, i) => (
        <div key={i} className="flex flex-col gap-3 md:flex-row">
          <TextField className="md:flex-1" label={t('about.address')} icon="link" inputMode="url" autoCapitalize="none" spellCheck={false} maxLength={300} value={l.url} onChange={(e) => set(i, { url: e.target.value })} error={wrong(i)} />
          <TextField className="md:flex-1" label={t('about.linkName')} maxLength={40} value={l.name} onChange={(e) => set(i, { name: e.target.value })} />
        </div>
      ))}
      {links.length < about.max_links ? <Button variant="secondary" className="self-start" onClick={() => setLinks((all) => [...all, { name: '', url: '' }])}><Icon name="plus" size="sm" />{t('about.addLink')}</Button> : null}
    </Form>
  );
}
