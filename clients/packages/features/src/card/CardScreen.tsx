import { t } from '@collabhub/i18n';
import { Banner, Skeleton } from '@collabhub/ui';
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

/** Takes the whole screen (browser chrome too) where the browser allows; leaving it closes the card. */
function useFullscreen(onLeave: () => void) {
  useEffect(() => {
    const root = document.documentElement;
    let entered = false;
    const change = () => {
      if (document.fullscreenElement) entered = true;
      else if (entered) onLeave();
    };
    document.addEventListener('fullscreenchange', change);
    if (root.requestFullscreen && !document.fullscreenElement) {
      root.requestFullscreen({ navigationUI: 'hide' }).catch(() => undefined);
    }
    return () => {
      document.removeEventListener('fullscreenchange', change);
      if (document.fullscreenElement) void document.exitFullscreen().catch(() => undefined);
    };
  }, [onLeave]);
}

/**
 * My Card: the member's CollabHub card, full screen, to show at a venue like
 * a physical members card. Its QR code is the member's profile link; a brand
 * scans it (in the app or with a phone camera) to open the profile. Shown in
 * absolute full screen; a tap anywhere puts it away.
 */
export function CardScreen({ onClose }: { onClose: () => void }) {
  const card = useCard();
  const me = useMe();
  useWakeLock();
  useFullscreen(onClose);

  useEffect(() => {
    const esc = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
    window.addEventListener('keydown', esc);
    return () => window.removeEventListener('keydown', esc);
  }, [onClose]);

  const c = card.data;
  // A portal: the page transition's transform would otherwise trap `fixed` inside the page.
  // The whole screen is one button: any tap puts the card away.
  return createPortal(
    <div role="dialog" aria-modal="true" aria-label={t('card.title')} className="fixed inset-0 z-50 bg-bg">
      <button
        type="button"
        onClick={onClose}
        aria-label={t('card.close')}
        className="flex size-full items-center justify-center p-4 pt-safe pb-safe outline-none md:p-8"
      >
        {card.isPending ? <Skeleton className="card-fit aspect-card-upright rounded-xl md:card-fit-wide md:aspect-card" /> : null}
        {card.isError ? <Banner>{errorMessage(card.error)}</Banner> : null}
        {c ? (
          <span className="card-fit block md:card-fit-wide">
            {/* The finish follows App Settings at once (the account copy), the rest comes from the card. */}
            <MemberCardView card={c} finish={me.data?.card_finish} shimmer={me.data?.card_shimmer} />
          </span>
        ) : null}
      </button>
    </div>,
    document.body,
  );
}
