import { t } from '@collabhub/i18n';
import { Banner, Button, Icon, Skeleton } from '@collabhub/ui';
import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { MemberCardView } from './MemberCardView';
import { useCard } from './queries';

/** Keeps the screen awake while the card is shown at the door, where supported. */
function useWakeLock() {
  useEffect(() => {
    let lock: { release: () => Promise<void> } | null = null;
    const nav = navigator as Navigator & { wakeLock?: { request: (t: 'screen') => Promise<{ release: () => Promise<void> }> } };
    const take = () => void nav.wakeLock?.request('screen').then((l) => (lock = l)).catch(() => undefined);
    take();
    const again = () => document.visibilityState === 'visible' && take();
    document.addEventListener('visibilitychange', again);
    return () => {
      document.removeEventListener('visibilitychange', again);
      void lock?.release().catch(() => undefined);
    };
  }, []);
}

/**
 * My Card: the member's CollabHub card, full screen, to show at a venue like
 * a physical members card. Its QR code is the member's profile link; a brand
 * scans it (in the app or with a phone camera) to open the profile.
 */
export function CardScreen({ onClose }: { onClose: () => void }) {
  const card = useCard();
  const me = useMe();
  useWakeLock();

  useEffect(() => {
    const esc = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
    window.addEventListener('keydown', esc);
    return () => window.removeEventListener('keydown', esc);
  }, [onClose]);

  const c = card.data;
  // A portal: the page transition's transform would otherwise trap `fixed` inside the page.
  return createPortal(
    <div role="dialog" aria-modal="true" aria-label={t('card.title')} className="fixed inset-0 z-50 flex flex-col overflow-y-auto bg-bg bg-backdrop pt-safe pb-safe">
      <div className="flex items-center justify-between px-5 py-4 md:px-8">
        <span className="ch-caps text-xs text-fg-muted">{t('card.title')}</span>
        <button
          type="button"
          onClick={onClose}
          aria-label={t('common.close')}
          className="tap flex size-11 items-center justify-center rounded-pill bg-surface text-fg ring-1 ring-border outline-focus focus-visible:outline-2"
        >
          <Icon name="close" size="sm" />
        </button>
      </div>

      <div className="mx-auto flex w-full max-w-sm flex-1 flex-col items-center justify-center gap-6 px-5 pb-8 md:max-w-2xl md:px-8">
        {card.isPending ? <Skeleton className="aspect-card-upright w-full rounded-xl md:aspect-card" /> : null}
        {card.isError ? <Banner>{errorMessage(card.error)}</Banner> : null}
        {c ? (
          <>
            {/* The finish follows App Settings at once (the account copy), the rest comes from the card. */}
            <MemberCardView card={c} finish={me.data?.card_finish} shimmer={me.data?.card_shimmer} />
            <p className="max-w-xs text-center text-sm text-fg-muted">{t('card.hint')}</p>
            <Button variant="quiet" onClick={onClose}>
              {t('common.done')}
            </Button>
          </>
        ) : null}
      </div>
    </div>,
    document.body,
  );
}
