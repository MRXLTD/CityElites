import { t } from '@collabhub/i18n';
import { Button, Card, FactTile, FactTiles, Sheet, useToast } from '@collabhub/ui';
import { useQuery } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import { useAction } from '../bookings/queries';
import { errorMessage } from '../errors';

/**
 * While My Card is open: a brand has scanned it and lets them in as a walk-in. They read
 * what it is and agree on their own phone, which checks them in (user decision 2026-12-30).
 */
export function WalkInSheet({ onIn }: { onIn: (code: string) => void }) {
  const api = useApi();
  const asked = useQuery({
    queryKey: ['card', 'walk-in'],
    queryFn: async () => unwrap(await api.GET('/me/card/walk-in')),
    refetchInterval: 3000,
    gcTime: 0,
  });
  const b = asked.data?.booking ?? null;
  const toast = useToast();
  const accept = useAction(b?.code ?? '', 'accept');
  const decline = useAction(b?.code ?? '', 'decline');
  const failed = (e: unknown) => toast.show(errorMessage(e), 'error');
  const busy = accept.isPending || decline.isPending;
  return (
    <Sheet
      open={b !== null}
      onOpenChange={() => undefined}
      title={b ? t('walkIn.title', { brand: b.brand }) : ''}
      closeLabel={t('common.close')}
      footer={
        <div className="grid grid-cols-2 gap-3">
          <Button size="lg" variant="secondary" disabled={busy} onClick={() => decline.mutate(undefined, { onSuccess: () => void asked.refetch(), onError: failed })}>{t('walkIn.no')}</Button>
          <Button size="lg" disabled={busy} onClick={() => accept.mutate(undefined, { onSuccess: () => { toast.show(t('walkIn.in')); if (b) onIn(b.code); }, onError: failed })}>{t('walkIn.agree')}</Button>
        </div>
      }
    >
      {b ? (
        <div className="flex flex-col gap-4">
          <Card tone="list" padding="none">
            {b.cover_url ? <img src={b.cover_url} alt="" className="aspect-video w-full object-cover" /> : null}
            <p className="px-4 py-3.5 font-display text-xl">{b.title}</p>
          </Card>
          <FactTiles>
            <FactTile icon="gift" label={t('facts.youReceive')} value={b.reward ?? ''} />
            <FactTile icon="camera" label={t('facts.youCreate')} value={b.content_summary ?? t('walkIn.nothing')} />
          </FactTiles>
          <p className="text-sm text-fg-muted">{t('walkIn.body', { brand: b.brand })}</p>
        </div>
      ) : null}
    </Sheet>
  );
}
