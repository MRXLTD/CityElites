import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, ListRow, Sheet, TextArea, TextField } from '@collabhub/ui';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { useReport, type Reason, type Subject } from './queries';

const REASONS: readonly Reason[] = ['fake', 'scam', 'abuse', 'explicit', 'false', 'illegal', 'other'];

/** Report a profile, an invitation or a conversation; a guest says who they are, so we can answer. */
export function ReportSheet({ open, onOpenChange, subject, title, name }: { open: boolean; onOpenChange: (open: boolean) => void; subject: Subject; title: string; /** Whose it is. */ name: string }) {
  const [round, setRound] = useState(0);
  return (
    <Sheet
      open={open}
      onOpenChange={(on) => {
        // The next one starts empty.
        if (on) setRound((n) => n + 1);
        onOpenChange(on);
      }}
      title={title}
      closeLabel={t('common.close')}
    >
      <ReportForm key={round} subject={subject} name={name} onDone={() => onOpenChange(false)} />
    </Sheet>
  );
}

function ReportForm({ subject, name, onDone }: { subject: Subject; name: string; onDone: () => void }) {
  const me = useMe();
  const guest = !me.data;
  const report = useReport();
  const [reason, setReason] = useState<Reason | null>(null);
  const [details, setDetails] = useState('');
  const [mine, setMine] = useState({ name: '', email: '' });

  if (report.isSuccess) {
    return (
      <div role="status" className="flex flex-col gap-6">
        <div className="flex flex-col gap-2">
          <p className="font-display text-2xl ch-head">{t('report.sentTitle')}</p>
          <p className="text-fg-muted">{t('report.sentBody', { email: report.data.email })}</p>
        </div>
        <Button size="lg" arrow={false} className="justify-center" onClick={onDone}>{t('report.done')}</Button>
      </div>
    );
  }

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (!reason) return;
    report.mutate({ subject, reason, details: details.trim() || undefined, ...(guest ? mine : {}) });
  };

  return (
    <form onSubmit={submit} className="flex flex-col gap-5">
      <p className="text-sm text-fg-muted">{t('report.body', { name })}</p>
      <div role="radiogroup" aria-label={t('report.reason')} className="flex flex-col gap-2">
        <p aria-hidden="true" className="ch-caps px-1 text-2xs text-fg-muted">{t('report.reason')}</p>
        <Card tone="list" padding="none">
          {REASONS.map((r) => (
            <button key={r} type="button" role="radio" aria-checked={reason === r} onClick={() => setReason(r)} className="tap flex min-h-12 w-full items-center gap-3 px-4 py-3 text-left outline-focus transition-colors transition-base hover:bg-surface-raised focus-visible:outline-2">
              <span className="flex-1">{t(`report.reasons.${r}`)}</span>
              {reason === r ? <Icon name="check" size="sm" className="text-accent" /> : null}
            </button>
          ))}
        </Card>
      </div>
      <TextArea label={t('report.details')} value={details} onChange={(e) => setDetails(e.target.value)} rows={4} maxLength={2000} required={reason === 'other'} />
      {guest ? (
        <>
          <TextField label={t('join.name')} icon="user" autoComplete="name" required value={mine.name} onChange={(e) => setMine((m) => ({ ...m, name: e.target.value }))} />
          <TextField label={t('join.email')} icon="mail" type="email" autoComplete="email" required value={mine.email} onChange={(e) => setMine((m) => ({ ...m, email: e.target.value }))} />
        </>
      ) : null}
      {report.error ? <Banner>{errorMessage(report.error)}</Banner> : null}
      <Button type="submit" size="lg" disabled={!reason || report.isPending || (reason === 'other' && details.trim() === '')}>{t('report.send')}</Button>
    </form>
  );
}

/** What a "more" button opens on a profile or in a conversation: Share (profiles, first of all: user decision 2026-12-30), Report and Block. */
export function MoreSheet({ open, onOpenChange, share, report, block, name }: { open: boolean; onOpenChange: (open: boolean) => void; share?: () => void; report?: { label: string; onClick: () => void }; /** Only between a brand and a creator. */ block?: () => void; name: string }) {
  return (
    <Sheet open={open} onOpenChange={onOpenChange} title={name} closeLabel={t('common.close')}>
      <Card tone="list" padding="none">
        {share ? <ListRow title={t('profile.share')} leading={<Icon name="share" size="sm" />} onClick={share} /> : null}
        {report ? <ListRow title={report.label} leading={<Icon name="flag" size="sm" />} onClick={report.onClick} /> : null}
        {block ? <ListRow title={t('block.action', { name })} leading={<Icon name="block" size="sm" className="text-negative" />} onClick={block} /> : null}
      </Card>
    </Sheet>
  );
}
