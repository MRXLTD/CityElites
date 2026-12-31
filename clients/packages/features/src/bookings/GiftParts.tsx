import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, Sheet, TextField, useToast } from '@collabhub/ui';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { useCollabPost, useGiftAddress, type useCollaboration } from './queries';

type C = NonNullable<ReturnType<typeof useCollaboration>['data']>;
type Address = { name: string; line1: string; line2: string; postal_code: string; city: string; country: string };

const FIELDS = [
  { key: 'name', label: 'gift.name', auto: 'name', max: 100 },
  { key: 'line1', label: 'gift.line1', auto: 'address-line1', max: 200 },
  { key: 'line2', label: 'gift.line2', auto: 'address-line2', max: 200 },
  { key: 'postal_code', label: 'gift.postalCode', auto: 'postal-code', max: 20 },
  { key: 'city', label: 'gift.city', auto: 'address-level2', max: 100 },
  { key: 'country', label: 'gift.country', auto: 'country-name', max: 100 },
] as const;

/** On its way to the creator, step by step: the address, the parcel, its arrival; or the code or the pick-up at once (user decision 2026-12-30). */
export function GiftCard({ c, onPosted }: { c: C; /** Something was done that the conversation shows. */ onPosted?: (c: C) => void }) {
  const toast = useToast();
  const sent = useCollabPost<{ note?: string }>(c.code, 'gift/sent');
  const received = useCollabPost(c.code, 'gift/received');
  const [asking, setAsking] = useState(false);
  const [note, setNote] = useState('');
  const g = c.gift;
  if (!g || !['confirmed', 'completed'].includes(c.status)) return null;
  const actions: string[] = c.available_actions;
  const brand = c.my_role === 'brand';
  const name = (brand ? c.creator.name : c.brand.name) ?? '';
  const failed = { onError: (e: unknown) => toast.show(errorMessage(e), 'error') };
  const a = g.address;
  const lines = a ? [a.name, a.line1, a.line2, [a.postal_code, a.city].filter(Boolean).join(' '), a.country].filter(Boolean) : [];
  const arrived = actions.includes('received') ? (
    <Button disabled={received.isPending} onClick={() => received.mutate(undefined, { ...failed, onSuccess: (next) => { toast.show(t('gift.receivedToast')); onPosted?.(next); } })}>
      <Icon name="check" size="sm" />
      {t(g.by === 'post' ? 'gift.received' : g.by === 'code' ? 'gift.done' : 'gift.collected')}
    </Button>
  ) : null;

  return (
    <Card className="flex flex-col gap-4">
      {g.by === 'post' ? (
        <>
          <div className="flex flex-col gap-1">
            <h2 className="font-display text-lg ch-head">{t(brand ? 'gift.sendTitle' : a ? 'gift.sendTitle' : 'gift.addressTitle', { name })}</h2>
            {a ? (
              <address className="leading-relaxed text-fg-muted not-italic">{lines.map((l) => <span key={l} className="block">{l}</span>)}</address>
            ) : (
              <p className="text-sm text-fg-muted">{t(brand ? 'gift.waitingAddress' : 'gift.addressBody', { name })}</p>
            )}
          </div>
          {g.sent_at ? (
            <div className="flex flex-col gap-1">
              <p className="flex items-center gap-2 font-display"><Icon name="send" size="sm" className="text-accent" />{t('gift.onItsWay', { date: formatDay(g.sent_at) })}</p>
              {g.note ? <p className="text-sm break-words text-fg-muted">{g.note}</p> : null}
              {brand && c.status === 'confirmed' ? <p className="text-sm text-fg-muted">{t('gift.waitingArrival', { name })}</p> : null}
            </div>
          ) : a && !brand ? <p className="text-sm text-fg-muted">{t('gift.waitingSent', { name })}</p> : null}
          {actions.includes('give_address') ? <Button variant={a ? 'secondary' : 'primary'} onClick={() => setAsking(true)}>{t(a ? 'gift.addressChange' : 'gift.addressAdd')}</Button> : null}
          {actions.includes('gift_sent') ? (
            <>
              <TextField label={t('gift.sentNote')} value={note} maxLength={300} onChange={(e) => setNote(e.target.value)} />
              <Button disabled={sent.isPending} onClick={() => sent.mutate({ note: note.trim() || undefined }, { ...failed, onSuccess: (next) => { toast.show(t('gift.sentToast')); onPosted?.(next); } })}>
                <Icon name="send" size="sm" />
                {t('gift.sent')}
              </Button>
            </>
          ) : null}
        </>
      ) : g.details ? (
        <div className="flex flex-col gap-2">
          <h2 className="font-display text-lg ch-head">{t(g.by === 'pickup' ? 'gift.pickup' : brand ? 'gift.codeTheirs' : 'gift.code')}</h2>
          <p className="leading-relaxed break-words whitespace-pre-line select-all">{g.details}</p>
          {g.by === 'code' && !brand ? (
            <Button size="sm" variant="secondary" className="self-start" onClick={() => void navigator.clipboard?.writeText(g.details ?? '').then(() => toast.show(t('gift.copied')))}>
              <Icon name="copy" size="sm" />
              {t('gift.copy')}
            </Button>
          ) : null}
        </div>
      ) : null}
      {arrived}
      <Sheet open={asking} onOpenChange={setAsking} title={t('gift.addressAdd')} description={t('gift.addressBody', { name })} closeLabel={t('common.close')}>
        <AddressForm c={c} onDone={(next) => { setAsking(false); toast.show(t('gift.addressSaved')); onPosted?.(next); }} />
      </Sheet>
    </Card>
  );
}

function AddressForm({ c, onDone }: { c: C; onDone: (next: C) => void }) {
  const save = useGiftAddress(c.code);
  const a = c.gift?.address;
  const [v, setV] = useState<Address>({ name: a?.name ?? c.creator.name ?? '', line1: a?.line1 ?? '', line2: a?.line2 ?? '', postal_code: a?.postal_code ?? '', city: a?.city ?? '', country: a?.country ?? '' });
  const send = (e: FormEvent) => {
    e.preventDefault();
    save.mutate({ ...v, line2: v.line2 || undefined }, { onSuccess: onDone });
  };
  return (
    <form onSubmit={send} className="flex flex-col gap-4">
      {FIELDS.map((f) => (
        <TextField key={f.key} label={t(f.label)} autoComplete={f.auto} maxLength={f.max} required={f.key !== 'line2'} value={v[f.key]} onChange={(e) => setV((had) => ({ ...had, [f.key]: e.target.value }))} />
      ))}
      {save.error ? <Banner>{errorMessage(save.error)}</Banner> : null}
      <Button type="submit" size="lg" disabled={save.isPending}>{t('gift.addressSave')}</Button>
    </form>
  );
}
