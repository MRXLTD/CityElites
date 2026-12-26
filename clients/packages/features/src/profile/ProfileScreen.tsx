import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, EmptyState, Marquee, PageHeader, PhotoCard, SegmentedControl, Sheet, Skeleton, Strip, TextArea, useToast, cx } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { ApiFailure } from '../api';
import { errorMessage, isPlanLimit } from '../errors';
import { Problem } from '../Problem';
import { formatDay, formatSlot } from '../format';
import { useHouseInvitations } from '../house/queries';
import { useGo } from '../links';
import { SaveButton } from '../house/SaveButton';
import { useMe } from '../session';
import { BlockSheet } from '../trust/BlockSheet';
import { MoreSheet, ReportSheet } from '../trust/ReportSheet';
import { AboutTab } from './AboutTab';
import { Pages } from './Pages';
import { OwnPhotoSheet, PhotoGallery } from './PhotoGallery';
import { ProfileCover, ProfileTop } from './ProfileTop';
import { People } from './People';
import { useInvite, useProfile } from './queries';
import { ShareProfile } from './ShareProfile';
import { useSlideshow } from './useSlideshow';

/** A creator's or brand's public profile, as in the original /{username} page. No Back link (user decision 2026-12-25). */
export function ProfileScreen({
  username,
  onOpenItem,
  onEdit,
  onWriteAbout,
  onResolved,
  onBlocked,
  onOpenBooking,
  guest,
}: {
  /** Your own profile is the Me tab: Settings opens the list (user decision 2026-12-19). */
  username: string;
  onOpenItem?: (code: string, type: 'influencer' | 'brand') => void;
  onEdit?: () => void;
  /** Your own empty About tab leads to writing it. */
  onWriteAbout?: () => void;
  /** Opened by a member code (a scanned card): called with the real username so the address can show it. */
  onResolved?: (username: string) => void;
  /** They are gone from here: somewhere else to be. */
  onBlocked?: () => void;
  /** The booking that has to be cancelled before blocking. */
  onOpenBooking?: (code: string) => void;
  /** A guest's view: no top bar, room for the Collaborate strip (`CollaborateStrip`, the shell's footer). */
  guest?: boolean;
}) {
  const [page, setPage] = useState(1);
  const q = useProfile(username, page);
  const go = useGo();
  const list = useRef<HTMLHeadingElement>(null);
  const [inviting, setInviting] = useState(false);
  // Tapping the photo opens it large with the others beside it; your own asks first (user decision 2026-12-26).
  const [photos, setPhotos] = useState<'ask' | 'large' | null>(null);
  const [chosen, setTab] = useState<'work' | 'about' | null>(null);
  const place = useRef<((at: number) => void) | null>(null);
  const me = useMe();
  const [trust, setTrust] = useState<'more' | 'report' | 'block' | null>(null);
  const resolved = q.data?.username;
  const slides = useSlideshow(resolved, q.data?.photos.length ?? 0, photos !== null);
  useEffect(() => setTab(null), [resolved]);
  useEffect(() => {
    if (resolved && resolved !== username && onResolved) onResolved(resolved);
  }, [resolved, username, onResolved]);
  if (q.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (q.isError) {
    const gone = q.error instanceof ApiFailure && q.error.status === 404;
    return (
      <div className="mx-auto max-w-6xl p-5 pt-safe md:px-8 md:pt-12">
        {gone ? <EmptyState icon="user" title={t('profile.goneTitle')} body={t(guest ? 'profile.goneGuest' : 'profile.goneBody')} /> : <Banner>{errorMessage(q.error)}</Banner>}
      </div>
    );
  }
  const p = q.data;
  const workTitle = p.type === 'brand' ? t('profile.active') : t('profile.work');
  // About comes first; empty (one's own), the page opens on Collaborations, and visitors have no tabs (user decision 2026-12-26).
  const tab = chosen ?? (p.about !== null ? 'about' : 'work');
  const tabs = p.about !== null || (p.is_me && onWriteAbout);
  const work = (
      <div className="flex flex-col gap-10">
        <section className="flex flex-col gap-4">
          <h2 ref={list} className="scroll-mt-20 font-display text-2xl ch-head tracking-tight">{workTitle}</h2>
          {p.items.length === 0 ? <p className="text-sm text-fg-muted">{t('profile.empty')}</p> : null}
          <div className="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3">
            {p.items.map((it) => (
              <PhotoCard
                key={`${it.id}-${it.date}`}
                src={it.cover_url}
                title={it.title}
                eyebrow={it.subtitle}
                meta={it.date ? <span>{formatDay(it.date, it.any_time)}</span> : undefined}
                onClick={onOpenItem && p.type === 'brand' ? () => onOpenItem(it.code, p.type) : undefined}
              />
            ))}
          </div>
          {p.pages > 1 ? (
            <Pages
              label={workTitle}
              page={page}
              pages={p.pages}
              onPage={(n) => {
                setPage(n);
                list.current?.scrollIntoView({ block: 'start' });
              }}
            />
          ) : null}
        </section>
        {p.collaborators?.people.length ? <People username={p.username} first={p.collaborators} onOpen={(u) => go(`/${u}`)} /> : null}
      </div>
  );

  return (
    <div className={cx('relative mx-auto max-w-6xl', guest ? 'pb-32' : 'pb-10')}>
      {p.photos.length ? <ProfileCover photos={p.photos.map((x) => x.photo_url)} place={place} /> : null}
      {/* Beside the menu: the photo, blurred, from the very top of the screen (under the bar),
          fading into the page: no box around it (user decision 2026-12-18). */}
      <div aria-hidden="true" className="bar-bleed pointer-events-none absolute inset-x-0 top-0 h-96 overflow-hidden max-md:hidden">
        {p.image_url ? <img src={p.image_url} alt="" className="absolute inset-0 size-full scale-150 object-cover opacity-80 blur-lg" /> : null}
        <div className="absolute inset-0 bg-bg/65" />
        <div className="absolute inset-x-0 bottom-0 h-1/2 bg-linear-to-t from-bg to-transparent" />
      </div>
      <PageHeader
        bar={!guest}
        title={p.name}
        actions={
          p.is_me && onEdit ? (
            <>
              {/* Nobody else sees a brand's page before it is approved. */}
              {me.data?.brand_waiting ? null : <ShareProfile username={p.username} name={p.name} />}
              <Button size="bar" variant="secondary" onClick={onEdit}>{t('profile.edit')}</Button>
            </>
          ) : !p.is_me ? (
            <>
              {p.can_invite ? <Button size="bar" onClick={() => setInviting(true)}>{t('profile.invite')}</Button> : null}
              {p.saved !== null ? <SaveButton size="lg" username={p.username} name={p.name} saved={p.saved} brand={p.type === 'brand'} /> : null}
              <ShareProfile username={p.username} name={p.name} />
              <BarButton icon="more" label={t('report.more')} onClick={() => setTrust('more')} />
            </>
          ) : undefined
        }
        hero={
          <ProfileTop
            p={p}
            guest={guest}
            onPhoto={() => (p.is_me ? (p.photos.length ? setPhotos('ask') : onEdit?.()) : setPhotos('large'))}
            index={slides.index}
            onIndex={slides.setIndex}
            onMove={(at) => place.current?.(at)}
            onHand={slides.stop}
          />
        }
      />
      {tabs ? (
        <div className="relative mt-8 flex flex-col gap-6">
          {/* Over the whole width, and swiped from anywhere on the page below (user decisions 2026-12-26). */}
          <div className="flex flex-col px-5 md:px-8">
            <SegmentedControl
              block
              label={t('profile.tabs')}
              value={tab}
              onValueChange={setTab}
              options={[{ value: 'about', label: t('profile.about') }, { value: 'work', label: t('profile.collaborations') }]}
            />
          </div>
          <Strip fit index={tab === 'work' ? 1 : 0} onIndex={(i) => setTab(i === 1 ? 'work' : 'about')}>
            <div className="px-5 pt-1 pb-8 md:px-8"><AboutTab p={p} onWrite={p.is_me ? onWriteAbout : undefined} /></div>
            <div className="px-5 pt-1 pb-8 md:px-8">{work}</div>
          </Strip>
        </div>
      ) : (
        <div className="relative mt-8 px-5 pb-8 md:px-8">{work}</div>
      )}
      <div className="relative flex flex-col px-5 md:px-8">
        {guest ? (
          <button type="button" onClick={() => setTrust('report')} className="self-start text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
            {t('report.profile', { name: p.name })}
          </button>
        ) : null}
      </div>
      {p.photos.length ? <PhotoGallery open={photos === 'large'} onOpenChange={(on) => setPhotos(on ? 'large' : null)} photos={p.photos} start={slides.index} name={p.name} /> : null}
      {p.is_me ? <OwnPhotoSheet open={photos === 'ask'} onOpenChange={(on) => setPhotos(on ? 'ask' : null)} onView={() => setPhotos('large')} onChange={() => onEdit?.()} /> : null}
      {p.can_invite ? <InviteSheet open={inviting} onOpenChange={setInviting} username={p.username} name={p.name} /> : null}
      {!p.is_me ? (
        <>
          <MoreSheet
            open={trust === 'more'}
            onOpenChange={(on) => setTrust(on ? 'more' : null)}
            name={p.name}
            report={{ label: t('report.profile', { name: p.name }), onClick: () => setTrust('report') }}
            block={me.data && me.data.account_type !== p.type ? () => setTrust('block') : undefined}
          />
          <ReportSheet open={trust === 'report'} onOpenChange={(on) => setTrust(on ? 'report' : null)} subject={{ kind: 'profile', username: p.username }} title={t('report.profile', { name: p.name })} name={p.name} />
          <BlockSheet open={trust === 'block'} onOpenChange={(on) => setTrust(on ? 'block' : null)} username={p.username} name={p.name} onBlocked={() => onBlocked?.()} onOpenBooking={(code) => onOpenBooking?.(code)} />
        </>
      ) : null}
    </div>
  );
}

/** The original "Offer" sheet: a brand picks one of its live invitations (and a date) for this creator. */
function InviteSheet({ open, onOpenChange, username, name }: { open: boolean; onOpenChange: (o: boolean) => void; username: string; name: string }) {
  const me = useMe();
  const list = useHouseInvitations('live');
  const [offer, setOffer] = useState<number | null>(null);
  const [slot, setSlot] = useState<number | null>(null);
  const [where, setWhere] = useState<number | null>(null);
  const [note, setNote] = useState('');
  const toast = useToast();
  const items = list.data?.data ?? [];
  const chosen = items.find((i) => i.id === offer);
  const invite = useInvite(chosen?.code ?? null);
  // Only dates still ahead with a place left: a full date would put the invite on a waitlist the creator cannot accept.
  const openDates = (chosen?.slots ?? []).filter((s) => new Date(s.starts_at).getTime() > Date.now() && s.held < s.capacity);

  return (
    <Sheet
      open={open}
      onOpenChange={onOpenChange}
      title={t('profile.inviteTitle', { name })}
      closeLabel={t('common.close')}
      footer={
        <Button
          size="lg"
          disabled={!offer || slot === null || invite.isPending || ((chosen?.locations.length ?? 0) > 1 && where === null)}
          onClick={() =>
            invite.mutate(
              { username, slot_id: slot ?? undefined, note: note || undefined, location_id: where ?? undefined },
              { onSuccess: () => { onOpenChange(false); toast.show(t('profile.invited')); }, onError: (e) => (isPlanLimit(e) ? undefined : toast.show(errorMessage(e), 'error')) },
            )
          }
        >
          {t('profile.inviteSend')}
        </Button>
      }
    >
      <div className="flex flex-col gap-5">
        {isPlanLimit(invite.error) ? <Problem error={invite.error} /> : null}
        {list.isSuccess && items.length === 0 ? <Banner tone="accent">{t(me.data?.brand_waiting ? 'errors.brand_not_approved' : 'profile.noInvitations')}</Banner> : null}
        <div role="radiogroup" aria-label={t('profile.inviteChoose')} className="flex flex-col gap-2">
          <p className="ch-caps px-1 text-2xs text-fg-muted">{t('profile.inviteChoose')}</p>
          {items.length ? <p className="px-1 text-sm text-fg-muted">{t('profile.inviteAnyone', { name })}</p> : null}
          {items.map((i) => (
            <button
              key={i.id}
              type="button"
              role="radio"
              aria-checked={offer === i.id}
              onClick={() => { setOffer(i.id); setSlot(null); setWhere(i.locations.length === 1 ? (i.locations[0]?.id ?? null) : null); }}
              className={cx('tap rounded-md px-4 py-3 text-left font-display outline-focus ring-1 focus-visible:outline-2', offer === i.id ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border')}
            >
              {i.title}
            </button>
          ))}
        </div>
        {chosen && openDates.length === 0 ? <p className="text-sm text-fg-muted">{t('invitation.noSlots')}</p> : null}
        {chosen && openDates.length ? (
          <div role="radiogroup" aria-label={t('profile.inviteDate')} className="flex flex-col gap-2">
            <p className="ch-caps px-1 text-2xs text-fg-muted">{t('profile.inviteDate')}</p>
            <div className="grid gap-2 sm:grid-cols-2">
              {openDates.map((s) => (
                <button
                  key={s.id}
                  type="button"
                  role="radio"
                  aria-checked={slot === s.id}
                  onClick={() => setSlot(s.id)}
                  className={cx('tap rounded-md px-4 py-3 text-left font-display text-sm outline-focus ring-1 focus-visible:outline-2', slot === s.id ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border')}
                >
                  {formatSlot(s.starts_at, s.any_time)}
                </button>
              ))}
            </div>
          </div>
        ) : null}
        {chosen && chosen.locations.length > 1 ? (
          <div role="radiogroup" aria-label={t('invitation.location')} className="flex flex-col gap-2">
            <p className="ch-caps px-1 text-2xs text-fg-muted">{t('invitation.location')}</p>
            <div className="flex flex-wrap gap-2">
              {chosen.locations.map((l) => (
                <button
                  key={l.id}
                  type="button"
                  role="radio"
                  aria-checked={where === l.id}
                  onClick={() => setWhere(l.id)}
                  className={cx('ch-caps tap rounded-control px-4 py-2.5 text-2xs outline-focus ring-1 focus-visible:outline-2', where === l.id ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border')}
                >
                  {l.label}
                </button>
              ))}
            </div>
          </div>
        ) : null}
        <TextArea label={t('profile.inviteNote')} rows={3} value={note} onChange={(e) => setNote(e.target.value)} />
      </div>
    </Sheet>
  );
}

/**
 * Guests on a public profile (user decision 2026-12-18): "Collaborate with
 * me/us" on the marquee video, a full-width strip flush to the bottom edge. It
 * asks whether to log in or to sign up (user decision 2026-12-26): on a creator's
 * page as a brand, on a brand's as a creator. Both lead back here.
 */
export function CollaborateStrip({ username, onLogin, onJoin }: { username: string; onLogin: () => void; onJoin: (as: 'influencer' | 'brand') => void }) {
  const q = useProfile(username);
  const [asking, setAsking] = useState(false);
  if (!q.data) return null;
  const label = q.data.type === 'brand' ? t('profile.collaborateUs') : t('profile.collaborateMe');
  return (
    <>
      <button type="button" aria-haspopup="dialog" onClick={() => setAsking(true)} className="tap flex h-14 w-full items-center overflow-hidden outline-focus focus-visible:outline-2">
        <span className="sr-only">{label}</span>
        <Marquee className="w-full" items={[label]} videoSrc="/gfx/video/landing-strip.mp4" />
      </button>
      <Sheet
        open={asking}
        onOpenChange={setAsking}
        title={t('profile.collaborateWith', { name: q.data.name })}
        closeLabel={t('common.close')}
        footer={
          <div className="grid grid-cols-2 gap-3">
            <Button variant="quiet" size="lg" onClick={onLogin}>{t('profile.collaborateLogin')}</Button>
            <Button size="lg" onClick={() => onJoin(q.data.type === 'brand' ? 'influencer' : 'brand')}>{t('profile.collaborateJoin')}</Button>
          </div>
        }
      >
        <p className="text-fg-muted">{t(q.data.type === 'brand' ? 'profile.collaborateAsCreator' : 'profile.collaborateAsBrand')}</p>
      </Sheet>
    </>
  );
}
