import { t } from '@collabhub/i18n';
import { Button, Card, FactTile, Icon, ListRow, MapView, Sheet, cx } from '@collabhub/ui';
import { useState } from 'react';
import { formatDay, slotTime, type SlotTime } from './format';
import { rewardsLine, type Reward } from './rewards';

/** What an invitation and a booking say in the same words, whoever reads them. */
export interface Agreed {
  collaboration_type: string | null;
  content_summary: string | null;
  deliver_days: number;
  brief: string | null;
  languages: { name: string }[];
}

type Place = { label: string; address: string; lat: number; lng: number };

/** Longer than this does not fit a tile: it stands in the list below. */
const SHORT = 60;

/** What they receive. A single short reward says all of it here; `RewardsList` below has the rest. */
export const rewardFits = (rewards: readonly Reward[]) => rewards.length === 1 && rewards[0]!.details.length <= SHORT && !['custom', 'gift_card'].includes(rewards[0]!.type);

export function ReceiveTile({ rewards, brand }: { rewards: readonly Reward[]; brand?: boolean }) {
  return <FactTile icon="gift" label={t(brand ? 'facts.theyReceive' : 'facts.youReceive')} value={rewardsLine(rewards)} detail={rewardFits(rewards) ? rewards[0]!.details : null} />;
}

/** How long there is for the content after the visit. */
export const deadline = (days: number): string => (days === 0 ? t('facts.flexible') : t('facts.within', { count: days }));

/** What they create: "1 Reel, 3 Stories", "Within 14 days". Attendance and gifts ask for nothing. `due` once there is a date. */
export function CreateTile({ of, brand, due }: { of: Agreed; brand?: boolean; due?: string | null }) {
  const nothing = of.collaboration_type === 'attendance' || of.collaboration_type === 'gift';
  const value = nothing ? t('facts.nothing') : of.content_summary ?? t(of.collaboration_type === 'advertisement' ? 'facts.anAd' : 'facts.aReview');
  return <FactTile icon="camera" label={t(brand ? 'facts.theyCreate' : 'facts.youCreate')} value={value} detail={nothing ? t(of.collaboration_type === 'gift' ? 'facts.noStrings' : 'facts.justCome') : due ?? deadline(of.deliver_days)} />;
}

export function WhenTile({ slot, people, action }: { slot: SlotTime | null; /** How many come. */ people: number; action?: React.ReactNode }) {
  const at = slot ? slotTime(slot) : null;
  return <FactTile icon="calendar" label={t('bookings.when')} value={slot ? formatDay(slot.starts_at, slot.any_time) : t('bookings.tbc')} detail={at && people > 1 ? t('facts.forPeople', { time: at, count: people }) : at} action={action} />;
}

/** An address opens Google Maps in a new tab on computers (user decision 2026-12-30); phones have Directions beside it, to choose their maps. */
export function AddressLink({ address, className, children }: { address: string; className?: string; children: React.ReactNode }) {
  return (
    <a href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`} target="_blank" rel="noopener noreferrer" className={cx('rounded-sm underline-offset-4 outline-focus hover:underline focus-visible:outline-2 pointer-coarse:pointer-events-none', className)}>
      {children}
    </a>
  );
}

/** With a brand that has no place of its own nobody goes anywhere (user decision 2026-12-30). */
export function RemoteTile() {
  return <FactTile icon="route" label={t('bookings.where')} value={t('locations.remote')} detail={t('facts.remote')} />;
}

/** Street and city, and the way there. */
export function WhereTile({ place }: { place: Place }) {
  return <FactTile icon="pin" label={t('bookings.where')} value={<AddressLink address={place.address}>{place.label}</AddressLink>} action={<Directions place={place} size="sm" />} />;
}

/** Opens the member's own maps: which one, they choose. */
export function Directions({ place, size }: { place: Place; size?: 'sm' }) {
  const [open, setOpen] = useState(false);
  const at = `${place.lat},${place.lng}`;
  const maps = [
    { name: 'Apple Maps', url: `https://maps.apple.com/?daddr=${at}` },
    { name: 'Google Maps', url: `https://www.google.com/maps/dir/?api=1&destination=${at}` },
    { name: 'Waze', url: `https://waze.com/ul?ll=${at}&navigate=yes` },
  ];
  return (
    <>
      <Button size={size} variant="secondary" className="gap-2" onClick={() => setOpen(true)}>
        <Icon name="route" size="sm" />
        {t('facts.directions')}
      </Button>
      <Sheet open={open} onOpenChange={setOpen} title={t('facts.directions')} description={place.address} closeLabel={t('common.close')}>
        <Card tone="list" padding="none">
          {maps.map((m) => (
            <ListRow key={m.name} title={m.name} trailing={<Icon name="arrowUpRight" size="sm" className="text-fg-muted" />} onClick={() => { setOpen(false); window.open(m.url, '_blank', 'noopener'); }} />
          ))}
        </Card>
      </Sheet>
    </>
  );
}

/** Where it is, on a small map, with the address and the way there. */
export function PlaceCard({ place }: { place: Place & { id: number } }) {
  return (
    <Card padding="none" className="overflow-hidden">
      {/* Only to look at: the buttons below lead there. */}
      <div aria-hidden="true" inert className="h-36 [&_.leaflet-control-container]:hidden">
        <MapView pins={[{ id: place.id, lat: place.lat, lng: place.lng, label: place.label }]} label={place.label} className="size-full" />
      </div>
      <div className="flex items-center justify-between gap-4 p-4">
        <p className="min-w-0"><AddressLink address={place.address}>{place.address}</AddressLink></p>
        <span className="shrink-0"><Directions place={place} size="sm" /></span>
      </div>
    </Card>
  );
}

/** The brand's words for the content, and what it may be in. */
export function WhatToShow({ of, title }: { of: Agreed; title?: string }) {
  const languages = of.languages.map((l) => l.name);
  if (!of.brief && !languages.length) return null;
  return (
    <section className="flex flex-col gap-2">
      <h2 className="font-display text-xl ch-head tracking-tight">{title ?? t('facts.whatToShow')}</h2>
      {of.brief ? <p className="leading-relaxed whitespace-pre-line text-fg-muted">{of.brief}</p> : null}
      {languages.length ? <p className="text-fg-muted">{inLanguages(languages)}</p> : null}
    </section>
  );
}

/** "In English or Latvian." */
export function inLanguages(names: string[]): string {
  const last = names.at(-1) ?? '';
  return names.length > 1 ? t('facts.languages', { list: names.slice(0, -1).join(', '), last }) : t('facts.language', { last });
}
