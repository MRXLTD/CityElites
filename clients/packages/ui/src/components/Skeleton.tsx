import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Columns, Column } from './Columns';
import { Tiles } from './Tiles';
import { useWide } from '../useWide';

/* A page that is still loading shows its own layout in grey, with a light that passes over
   it, and is filled in where it stands: never one block or a spinner in place of a page
   (user decision 2026-12-30). What is known already (titles, tabs, pills) is the real thing. */

/** One grey shape. */
export function Skeleton({ className }: { className?: string }) {
  return <div data-skeleton aria-hidden="true" className={cx('ch-bone rounded-md bg-surface-raised', className)} />;
}

/** A surface with lines on it; the light passes over all of it at once. */
function Slab({ className, children }: { className?: string; children?: ReactNode }) {
  return (
    <div data-skeleton aria-hidden="true" className={cx('ch-bone rounded-lg bg-surface ring-1 ring-inset ring-border', className)}>
      {children}
    </div>
  );
}

const line = (className: string) => <span className={cx('block max-w-full rounded-pill bg-surface-raised', className)} />;

/** An invitation or a booking to come (`PhotoCard`). */
export function SkeletonCard({ small }: { small?: boolean }) {
  if (small) {
    return (
      <div className="flex min-w-0 flex-col gap-2">
        <Slab className="ch-card-photo mb-0.5">{null}</Slab>
        {line('h-3.5 w-3/4')}
        {line('h-2.5 w-1/2')}
        {line('h-2.5 w-2/3')}
      </div>
    );
  }
  return (
    <Slab className="ch-card-photo ch-card-wide flex flex-col justify-end gap-2.5 p-4">
      {line('h-2.5 w-24')}
      {line('h-5 w-1/2')}
      {line('h-3 w-1/3')}
    </Slab>
  );
}

/** Rows to come on one surface; `lead`: what stands at their left, `title`: the group has one. */
export function SkeletonRows({ count = 3, lead, title }: { count?: number; lead?: 'round' | 'photo'; title?: boolean }) {
  return (
    <div className="flex flex-col gap-3">
      {title ? <Skeleton className="ml-4 h-3 w-24 rounded-pill" /> : null}
      <Slab>
        {Array.from({ length: count }, (_, i) => (
          <div key={i} className={cx('flex items-center gap-4 p-4', i > 0 && 'border-t border-border')}>
            {lead ? <span className={cx('block shrink-0 bg-surface-raised', lead === 'round' ? 'size-11 rounded-round' : 'size-20 rounded-md')} /> : null}
            <span className="flex min-w-0 flex-1 flex-col gap-2.5">
              {line(cx('h-3.5', i % 3 === 1 ? 'w-1/4' : 'w-2/5'))}
              {line(cx('h-2.5', i % 2 ? 'w-3/5' : 'w-1/2'))}
            </span>
          </div>
        ))}
      </Slab>
    </div>
  );
}

/** Conversations to come: a card each, two in a row on desktops. */
export function SkeletonConversations({ count = 6 }: { count?: number }) {
  return (
    <Slab className="divide-y divide-border">
      {Array.from({ length: count }, (_, i) => (
        <div key={i} className="flex items-center gap-5 p-3">
          <span className="block size-18 shrink-0 rounded-md bg-surface-raised" />
          <span className="flex min-w-0 flex-1 flex-col gap-2.5">
            {line(cx('h-4', i % 2 ? 'w-1/3' : 'w-1/2'))}
            {line(cx('h-3', i % 3 ? 'w-3/5' : 'w-2/5'))}
            {line(cx('h-3', i % 2 ? 'w-1/2' : 'w-3/4'))}
          </span>
        </div>
      ))}
    </Slab>
  );
}

/** One group of fields to come, with its title. */
export function SkeletonFields({ fields = 2 }: { fields?: number }) {
  return (
    <div className="flex flex-col gap-3">
      <Skeleton className="ml-4 h-3 w-24 rounded-pill" />
      <Slab className="flex flex-col gap-5 p-4 md:p-5">
        {Array.from({ length: fields }, (_, i) => (
          <span key={i} className="flex flex-col gap-2.5">
            {line(cx('h-2.5', i % 2 ? 'w-24' : 'w-16'))}
            {line('h-11 w-full')}
          </span>
        ))}
      </Slab>
    </div>
  );
}

/** A page of fields to come, in two columns on wide screens. */
export function SkeletonForm({ left = [1, 3], right = [2, 2] }: { left?: number[]; right?: number[] }) {
  return (
    <Columns>
      <Column>{left.map((n, i) => <SkeletonFields key={i} fields={n} />)}</Column>
      <Column>{right.map((n, i) => <SkeletonFields key={i} fields={n} />)}</Column>
    </Columns>
  );
}

/** An invitation or a booking to come: its photo and words, its facts at the side. */
/** `person`: beside the photo, on a desktop, it begins with who it is with. */
export function SkeletonDetail({ person }: { person?: boolean }) {
  const wide = useWide();
  return (
    <Columns layout="aside">
      <Column>
        <Slab className="aspect-cover" />
        <div className="flex flex-col gap-3">
          <Skeleton className="h-8 w-3/5 rounded-pill" />
          <Skeleton className="h-3.5 w-full rounded-pill" />
          <Skeleton className="h-3.5 w-full rounded-pill" />
          <Skeleton className="h-3.5 w-2/5 rounded-pill" />
        </div>
      </Column>
      <Column place="aside">
        {person && wide ? <SkeletonRows count={1} lead="round" /> : null}
        <SkeletonRows count={4} />
        <Skeleton className="h-12 w-full rounded-control" />
      </Column>
    </Columns>
  );
}

/** Home's mosaic to come. */
export function SkeletonTiles({ hero = true }: { hero?: boolean }) {
  const tile = (key: number, className?: string) => (
    <Slab key={key} className={cx('flex flex-col justify-end gap-2.5 p-4 md:p-5', className)}>
      {line('h-6 w-1/4')}
      {line('h-3 w-1/2')}
    </Slab>
  );
  return (
    <Tiles>
      {hero ? tile(0, 'ch-tile-hero') : null}
      {tile(1, 'ch-tile-tall')}
      {[2, 3, 4, 5].map((n) => tile(n))}
    </Tiles>
  );
}

/** A profile to come: the big photo's place on phones, a square one beside the words on wider screens. */
export function SkeletonProfile() {
  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-8 px-5 pb-10 md:px-8 md:pt-22 xl:pt-8">
      <div className="flex flex-col gap-6 max-md:pt-60 md:flex-row md:gap-10">
        <Skeleton className="aspect-square w-72 shrink-0 rounded-xl max-md:hidden" />
        <div className="flex min-w-0 flex-1 flex-col gap-4 md:justify-center">
          <Skeleton className="h-6 w-24 rounded-pill" />
          <Skeleton className="h-10 w-3/5 rounded-pill" />
          <Skeleton className="h-3.5 w-2/5 rounded-pill" />
          <div className="mt-2 flex gap-3">{[0, 1, 2].map((n) => <Skeleton key={n} className="h-9 max-w-28 flex-1 rounded-control" />)}</div>
          <div className="mt-2 flex justify-between gap-6 md:justify-start md:gap-14">
            {[0, 1, 2].map((n) => (
              <span key={n} className="flex flex-col gap-2.5">
                <Skeleton className="h-2.5 w-20 rounded-pill" />
                <Skeleton className="h-5 w-14 rounded-pill" />
              </span>
            ))}
          </div>
        </div>
      </div>
      <Skeleton className="h-8 w-full rounded-control" />
      <div className="grid gap-3 md:grid-cols-3 md:gap-4">
        {[0, 1, 2].map((n) => (
          <Slab key={n} className="flex flex-col gap-3 p-5">
            {line('h-2.5 w-24')}
            {line('h-5 w-4/5')}
            {line('h-5 w-1/2')}
          </Slab>
        ))}
      </div>
    </div>
  );
}

/** A conversation to come: bubbles from both sides. */
export function SkeletonBubbles({ count = 6 }: { count?: number }) {
  const bubbles = ['h-11 w-52', 'h-11 w-40 self-end', 'h-16 w-64', 'h-11 w-48 self-end', 'h-11 w-28 self-end', 'h-20 w-60'];
  return (
    <div className="flex flex-col gap-3">
      {bubbles.slice(0, count).map((c) => (
        <Skeleton key={c} className={cx('max-w-full rounded-lg', c)} />
      ))}
    </div>
  );
}

/** A long text to come. */
export function SkeletonText({ parts = 4 }: { parts?: number }) {
  return (
    <div className="flex flex-col gap-10">
      {Array.from({ length: parts }, (_, i) => (
        <div key={i} className="flex flex-col gap-3">
          <Skeleton className={cx('mb-2 h-6 rounded-pill', i % 2 ? 'w-1/3' : 'w-2/5')} />
          <Skeleton className="h-3 w-full rounded-pill" />
          <Skeleton className="h-3 w-full rounded-pill" />
          <Skeleton className={cx('h-3 rounded-pill', i % 2 ? 'w-3/5' : 'w-4/5')} />
        </div>
      ))}
    </div>
  );
}
