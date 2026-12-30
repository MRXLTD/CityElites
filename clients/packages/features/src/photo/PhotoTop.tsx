import { t } from '@collabhub/i18n';
import { Cover, PhotoDots, Strip } from '@collabhub/ui';
import { useRef, useState, type ReactNode } from 'react';
import { ProfileCover } from '../profile/ProfileTop';

export interface PhotoTopProps {
  images: string[];
  title: string;
  /** When, or what else belongs right below the title. */
  detail?: string | null;
  /** How it stands: a Pill. */
  tag?: ReactNode;
}

/**
 * The top of a booking (user decision 2026-12-30, picture 2A): on phones the photo
 * fills it as on a profile, and the title, the date and the status stand at its
 * foot. The photo goes into the page before the header, the words are its hero.
 */
export function usePhotoTop({ images, title, detail, tag }: PhotoTopProps) {
  const place = useRef<((at: number) => void) | null>(null);
  const [index, setIndex] = useState(0);
  const label = (n: number) => t('discover.photoN', { n });
  return {
    photo: images.length ? <ProfileCover photos={images} place={place} /> : null,
    hero: (
      <div className="relative px-5">
        {images.length ? (
          <div className="ch-cover-room-large relative -mx-5">
            <Strip label={title} index={index} onIndex={setIndex} onMove={(at) => place.current?.(at)} className="size-full">
              {images.map((src) => <span key={src} className="block size-full" />)}
            </Strip>
            <div className="ch-cover-dots"><PhotoDots kind="photos" photos={images} index={index} onIndex={setIndex} photoLabel={label} /></div>
          </div>
        ) : null}
        <h1 data-page-title="" className="font-display text-4xl ch-head leading-tight tracking-tight break-words">{title}</h1>
        {detail || tag ? (
          <div className="mt-1.5 flex items-center justify-between gap-3 pb-5">
            <p className="min-w-0 text-lg">{detail}</p>
            {tag ? <span className="flex shrink-0">{tag}</span> : null}
          </div>
        ) : <div className="h-5" />}
      </div>
    ),
  };
}

/** From tablets up: the same on a card. */
export function PhotoCardTop({ images, title, detail, tag, heading = true, muted }: PhotoTopProps & { heading?: boolean; muted?: boolean }) {
  const Title = heading ? 'h1' : 'h2';
  return (
    <Cover images={images} label={title} photoLabel={(n) => t('discover.photoN', { n })} muted={muted}>
      <Title data-page-title={heading ? '' : undefined} className="font-display text-3xl ch-head leading-tight tracking-tight">{title}</Title>
      {detail || tag ? (
        <div className="flex items-end justify-between gap-3">
          <p className="min-w-0 text-base">{detail}</p>
          {tag ? <span className="flex shrink-0">{tag}</span> : null}
        </div>
      ) : null}
    </Cover>
  );
}
