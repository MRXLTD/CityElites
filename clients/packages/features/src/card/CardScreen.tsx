import { t } from '@collabhub/i18n';
import { Banner, Skeleton } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { TodayPins } from '../bookings/TodayPins';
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

/** True on short screens (a phone turned sideways), where the card needs a denser layout. */
function useShortScreen() {
  const query = '(max-height: 32rem)';
  const [short, setShort] = useState(() => typeof window !== 'undefined' && window.matchMedia(query).matches);
  useEffect(() => {
    const mq = window.matchMedia(query);
    const on = () => setShort(mq.matches);
    mq.addEventListener('change', on);
    return () => mq.removeEventListener('change', on);
  }, []);
  return short;
}

/**
 * My Card: the member's card, full screen, to show a brand like
 * a physical members card. It is the visit pass: the brand scans its QR (the
 * member's profile link) and checks today's booking in after comparing the
 * photo; a phone camera opens the profile. On a visit day a PIN per booking is
 * offered underneath as the fallback. It fills
 * the app (not the browser's full-screen mode), follows the screen's
 * orientation, and a tap anywhere puts it away.
 */
export function CardScreen({ onClose }: { onClose: () => void }) {
  const card = useCard();
  const me = useMe();
  useWakeLock();
  const short = useShortScreen();

  useEffect(() => {
    const esc = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
    window.addEventListener('keydown', esc);
    return () => window.removeEventListener('keydown', esc);
  }, [onClose]);

  const c = card.data;
  // A portal: the page transition's transform would otherwise trap `fixed` inside the page.
  // The whole screen is one button: any tap puts the card away.
  return createPortal(
    // The PIN panel sits under the card; on a phone turned sideways, beside it. The
    // card is sized to the stage that is left (card-stage), so it always fits.
    <div role="dialog" aria-modal="true" aria-label={t('card.title')} className="fixed inset-0 z-50 flex flex-col items-center bg-stage px-safe pb-safe short:flex-row">
      <button
        type="button"
        onClick={onClose}
        aria-label={t('card.close')}
        className="card-stage flex min-h-0 w-full min-w-0 flex-1 items-center self-stretch justify-center p-4 pt-safe outline-none"
      >
        {card.isPending ? <Skeleton className="aspect-card-upright rounded-member portrait:card-fit landscape:card-fit-wide landscape:aspect-card" /> : null}
        {card.isError ? <Banner>{errorMessage(card.error)}</Banner> : null}
        {c ? (
          <span className="block portrait:card-fit landscape:card-fit-wide">
            {/* The finish follows App Settings at once (the account copy), the rest comes from the card. */}
            <MemberCardView dense={short} card={c} finish={me.data?.card_finish} shimmer={me.data?.card_shimmer} />
          </span>
        ) : null}
      </button>
      {/* Outside the dismiss button: asking for a PIN must not put the card away. */}
      <div className="w-full max-w-md shrink-0 px-4 pb-4 empty:hidden short:w-80 short:pb-0 short:pl-0">
        <TodayPins />
      </div>
    </div>,
    document.body,
  );
}
