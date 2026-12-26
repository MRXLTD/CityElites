import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Icon, ListRow, Pill, Sheet, TextField } from '@collabhub/ui';
import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router';
import { errorMessage, fieldError } from '../errors';
import { useMe } from '../session';
import { useChooseBrand, useOpenBrand } from './queries';

/** The brands of one login: change over, or open another (user decision 2026-12-25). */
export function BrandSheet({ open, onOpenChange, onChanged }: { open: boolean; onOpenChange: (open: boolean) => void; /** Another brand is shown now: its first page. */ onChanged: () => void }) {
  const me = useMe();
  const choose = useChooseBrand();
  const add = useOpenBrand();
  const [adding, setAdding] = useState(false);
  const [name, setName] = useState('');
  const brands = me.data?.brands ?? [];

  const close = (on: boolean) => {
    if (!on) {
      choose.reset();
      add.reset();
      setAdding(false);
      setName('');
    }
    onOpenChange(on);
  };
  // The answer takes this page away (another brand has its own), and a mutation's callback with it: a promise still answers.
  const then = (change: Promise<unknown>) =>
    void change.then(
      () => {
        close(false);
        onChanged();
      },
      () => undefined,
    );
  const send = (e: FormEvent) => {
    e.preventDefault();
    if (name.trim() && !add.isPending) then(add.mutateAsync(name.trim()));
  };

  return (
    <Sheet open={open} onOpenChange={close} title={t(adding ? 'brands.add' : 'brands.title')} closeLabel={t('common.close')}>
      {adding ? (
        <form onSubmit={send} className="flex flex-col gap-5">
          <p className="text-fg-muted">{t('brands.addBody')}</p>
          <TextField label={t('brands.name')} icon="star" autoComplete="organization" required value={name} onChange={(e) => setName(e.target.value)} error={fieldError(add.error, 'business_name')} />
          {add.error && !fieldError(add.error, 'business_name') ? <Banner>{errorMessage(add.error)}</Banner> : null}
          <Button type="submit" size="lg" disabled={!name.trim() || add.isPending}>{t('brands.addDo')}</Button>
        </form>
      ) : (
        <div className="flex flex-col gap-5">
          {choose.error ? <Banner>{errorMessage(choose.error)}</Banner> : null}
          <Card tone="list" padding="none">
            {brands.map((b) => (
              <ListRow
                key={b.code}
                title={b.name}
                subtitle={b.current ? t('brands.current') : undefined}
                tag={b.paused ? <Pill state="warning">{t('brands.paused')}</Pill> : b.waiting ? <Pill state="warning">{t('brands.waiting')}</Pill> : undefined}
                leading={<Avatar name={b.name} src={b.image_url ?? undefined} size="sm" />}
                trailing={b.current ? <Icon name="check" size="sm" className="text-accent" /> : <Icon name="chevron" size="sm" className="text-fg-muted" />}
                onClick={choose.isPending ? undefined : () => (b.current ? close(false) : then(choose.mutateAsync(b.code)))}
              />
            ))}
          </Card>
          <Button variant="secondary" className="w-full" onClick={() => setAdding(true)}>
            <Icon name="plus" size="sm" />
            {t('brands.add')}
          </Button>
        </div>
      )}
    </Sheet>
  );
}

/** On the pages between the login and the app: one brand may be shut or unfinished while another is open. */
export function OtherBrands({ className }: { className?: string }) {
  const me = useMe();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  if ((me.data?.brands.length ?? 0) < 2) return null;
  return (
    <>
      <button type="button" className={className} onClick={() => setOpen(true)}>{t('brands.change')}</button>
      <BrandSheet open={open} onOpenChange={setOpen} onChanged={() => navigate('/', { replace: true })} />
    </>
  );
}
