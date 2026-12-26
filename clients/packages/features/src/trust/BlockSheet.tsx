import { t } from '@collabhub/i18n';
import { Banner, Button, Sheet, useToast } from '@collabhub/ui';
import { ApiFailure } from '../api';
import { errorMessage } from '../errors';
import { useBlock } from './queries';

/** Asks once, then blocks. A confirmed booking still ahead has to be cancelled first. */
export function BlockSheet({ open, onOpenChange, username, name, onBlocked, onOpenBooking }: { open: boolean; onOpenChange: (open: boolean) => void; username: string; name: string; onBlocked: () => void; onOpenBooking: (code: string) => void }) {
  const block = useBlock();
  const toast = useToast();
  const failure = block.error instanceof ApiFailure ? block.error.error : null;
  const booked = failure?.code === 'open_bookings' ? String((failure.context as { code?: string } | undefined)?.code ?? '') : '';
  return (
    <Sheet
      open={open}
      onOpenChange={(on) => {
        if (!on) block.reset();
        onOpenChange(on);
      }}
      title={t('block.title', { name })}
      closeLabel={t('common.close')}
    >
      <div className="flex flex-col gap-5">
        <p className="text-fg-muted">{t('block.body', { name })}</p>
        {booked ? <Banner>{t('block.booked', { name })}</Banner> : block.error ? <Banner>{errorMessage(block.error)}</Banner> : null}
        <div className="flex flex-wrap gap-3 [&>button]:grow">
          {booked ? (
            <Button onClick={() => onOpenBooking(booked)}>{t('block.openBooking')}</Button>
          ) : (
            <Button
              disabled={block.isPending}
              onClick={() =>
                block.mutate(username, {
                  onSuccess: () => {
                    toast.show(t('block.done', { name }));
                    onOpenChange(false);
                    onBlocked();
                  },
                })
              }
            >
              {t('block.confirm')}
            </Button>
          )}
          <Button variant="secondary" onClick={() => onOpenChange(false)}>{t('block.keep')}</Button>
        </div>
      </div>
    </Sheet>
  );
}
