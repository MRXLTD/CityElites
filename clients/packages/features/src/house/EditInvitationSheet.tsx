import { t } from '@collabhub/i18n';
import { Button, Sheet, Switch, TextArea, TextField, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import type { useHouseInvitation} from './queries';
import { useHouseOptions, useUpdateInvitation } from './queries';

type Inv = NonNullable<ReturnType<typeof useHouseInvitation>['data']>;

/** The original edit-offer wizard as one drawer: every field the brand set when publishing. */
export function EditInvitationSheet({ inv, open, onOpenChange }: { inv: Inv; open: boolean; onOpenChange: (o: boolean) => void }) {
  const save = useUpdateInvitation(inv.code);
  const options = useHouseOptions();
  const toast = useToast();
  const [f, setF] = useState<Record<string, string>>({});
  const [allow, setAllow] = useState(false);
  const limits = options.data?.limits;

  useEffect(() => {
    if (!open) return;
    setF({
      title: inv.title,
      description: inv.description,
      brief: inv.brief,
      cash_amount: inv.payment.cash_amount != null ? String(inv.payment.cash_amount) : '',
      cash_description: inv.payment.cash_description ?? '',
      comped_description: inv.payment.comped_description ?? '',
      min_followers: inv.min_followers != null ? String(inv.min_followers) : '',
      guests_allowed: String(inv.guests_allowed),
    });
    setAllow(inv.allow_ineligible_to_apply);
  }, [open, inv]);

  const set = (k: string) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));
  const err = (k: string) => (save.error as { error?: { context?: { errors?: Record<string, string[]> } } } | null)?.error?.context?.errors?.[k]?.[0];
  const cash = inv.payment.type === 'cash' || inv.payment.type === 'both';
  const comped = inv.payment.type !== 'cash';
  const hint = limits ? t('builder.minChars', { count: limits.description_min }) : undefined;

  const submit = () =>
    save.mutate(
      {
        title: f.title ?? '',
        description: f.description ?? '',
        brief: f.brief ?? '',
        ...(cash ? { cash_amount: f.cash_amount ? Number(f.cash_amount) : null, cash_description: f.cash_description || null } : {}),
        ...(comped ? { comped_description: f.comped_description || null } : {}),
        ...(f.min_followers ? { min_followers: Number(f.min_followers) } : {}),
        guests_allowed: Number(f.guests_allowed || 0),
        allow_ineligible_to_apply: allow,
      },
      { onSuccess: () => { onOpenChange(false); toast.show(t('builder.saved')); }, onError: (e) => toast.show(errorMessage(e), 'error') },
    );

  return (
    <Sheet
      open={open}
      onOpenChange={onOpenChange}
      title={t('builder.editTitle')}
      closeLabel={t('common.close')}
      footer={<Button size="lg" disabled={save.isPending} onClick={submit}>{t('builder.saveChanges')}</Button>}
    >
      <div className="flex flex-col gap-4">
        <TextField label={t('builder.name')} value={f.title ?? ''} onChange={set('title')} maxLength={60} error={err('title')} />
        <TextArea label={t('builder.description')} hint={hint} value={f.description ?? ''} onChange={set('description')} maxLength={limits?.description_max} error={err('description')} />
        <TextArea label={t('builder.brief')} hint={hint} value={f.brief ?? ''} onChange={set('brief')} maxLength={limits?.description_max} error={err('brief')} />
        {cash ? (
          <>
            <TextField label={t('builder.cashAmount')} type="number" inputMode="decimal" min={1} value={f.cash_amount ?? ''} onChange={set('cash_amount')} error={err('cash_amount')} />
            <TextArea label={t('builder.cashDescription')} rows={3} value={f.cash_description ?? ''} onChange={set('cash_description')} error={err('cash_description')} />
          </>
        ) : null}
        {comped ? <TextArea label={t('builder.compedDescription')} rows={3} value={f.comped_description ?? ''} onChange={set('comped_description')} error={err('comped_description')} /> : null}
        <div className="grid grid-cols-2 gap-3">
          <TextField label={t('builder.minFollowers')} icon="user" type="number" min={limits?.min_followers} value={f.min_followers ?? ''} onChange={set('min_followers')} error={err('min_followers')} />
          <TextField label={t('builder.guests')} type="number" min={0} max={5} value={f.guests_allowed ?? ''} onChange={set('guests_allowed')} error={err('guests_allowed')} />
        </div>
        <div className="flex items-center justify-between gap-4 rounded-md bg-surface px-4 py-3 ring-1 ring-border">
          <label htmlFor="allow-inel" className="text-sm">{t('builder.allowIneligible')}</label>
          <Switch id="allow-inel" checked={allow} onCheckedChange={setAllow} label={t('builder.allowIneligible')} />
        </div>
      </div>
    </Sheet>
  );
}
