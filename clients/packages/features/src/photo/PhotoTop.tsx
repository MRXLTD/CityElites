import { t } from '@collabhub/i18n';
import { Cover, PhotoDots, PhotoFacts, Strip, type IconName } from '@collabhub/ui';
import { useRef, useState, type ReactNode } from 'react';
import { ProfileCover } from '../profile/ProfileTop';

export interface PhotoTopProps {
  images: string[];
  title: string;
  /** When, or what else belongs right below the title. */
  detail?: string | null;
  /** How it stands: a Pill. */
  tag?: ReactNode;
  /** A short line above the title: whose it is and what kind. */
  eyebrow?: string | null;
  /** What matters most, each with its icon, in place of `detail` on the card (user decision 2026-12-30). */
  facts?: { icon: IconName; text: string; /** Not on phones, where a tile right below says it (user decision 2026-12-30: the dates). */ wide?: boolean }[];
}

/**
 * The top of a booking (user decision 2026-12-30, picture 2A): on phones the photo
 * fills it as on a profile, and the title, the date and the status stand at its
 * foot. The photo goes into the page before the header, the words are its hero.
 */
export function usePhotoTop({ images, title, detail, tag, eyebrow, facts = [] }: PhotoTopProps) {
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
        {tag ? <span className="mb-2 flex">{tag}</span> : null}
        {eyebrow ? <p className="ch-caps mb-1 truncate text-2xs text-fg-muted">{eyebrow}</p> : null}
        <h1 data-page-title="" className="font-display text-4xl ch-head leading-tight tracking-tight break-words">{title}</h1>
        <div className="mt-2 pb-5">{facts.length ? <PhotoFacts facts={facts} /> : detail ? <p className="text-lg">{detail}</p> : null}</div>
      </div>
    ),
  };
}

/** From tablets up, and in the drawer of an invitation: the same on a card, the tag at its top left. */
export function PhotoCardTop({ images, title, detail, tag, eyebrow, facts = [], heading = true, muted }: PhotoTopProps & { heading?: boolean; muted?: boolean }) {
  const Title = heading ? 'h1' : 'h2';
  return (
    <Cover images={images} label={title} photoLabel={(n) => t('discover.photoN', { n })} muted={muted} tag={tag}>
      {eyebrow ? <p className="ch-caps truncate text-2xs opacity-85">{eyebrow}</p> : null}
      <Title data-page-title={heading ? '' : undefined} className="font-display text-2xl ch-head leading-tight tracking-tight sm:text-3xl">{title}</Title>
      {facts.length ? <PhotoFacts facts={facts} /> : detail ? <p className="text-base">{detail}</p> : null}
    </Cover>
  );
}
