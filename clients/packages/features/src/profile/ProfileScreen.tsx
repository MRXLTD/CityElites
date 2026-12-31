import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, Marquee, PageHeader, QuietLink, SegmentedControl, Sheet, Strip, TextArea, useToast, cx, SkeletonProfile } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { errorMessage, isPlanLimit } from '../errors';
import { Problem } from '../Problem';
import { formatSlot } from '../format';
import { useHouseInvitations } from '../house/queries';
import { useGo } from '../links';
import { SaveButton } from '../house/SaveButton';
import { useMe } from '../session';
import { BlockSheet } from '../trust/BlockSheet';
import { MoreSheet, ReportSheet } from '../trust/ReportSheet';
import { AboutTab } from './AboutTab';
import { HiddenProfile, whyHidden } from './HiddenProfile';
import { OwnPhotoSheet, PhotoGallery } from './PhotoGallery';
import { ProfileCover, ProfileTop } from './ProfileTop';
import { People } from './People';
import { useInvite, useProfile } from './queries';
import { useShareProfile } from './ShareProfile';
import { PlacesSheet } from './PlacesSheet';
import { Work } from './Work';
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
  onInvited,
  guest,
  onLogin,
  onAccess,
}: {
  /** Your own profile is the Me tab: Settings opens the list (user decision 2026-12-19). */
  username: string;
  /** A card of theirs: an open invitation, or a collaboration that is over (`past`: its code). */
  onOpenItem: (item: { code: string; past: string | null; mine: boolean }) => void;
  onEdit?: () => void;
  /** Your own empty About tab leads to writing it. */
  onWriteAbout?: () => void;
  /** Opened by a member code (a scanned card): called with the real username so the address can show it. */
  onResolved?: (username: string) => void;
  /** They are gone from here: somewhere else to be. */
  onBlocked?: () => void;
  /** The booking that has to be cancelled before blocking. */
  onOpenBooking?: (code: string) => void;
  /** Just invited: to the conversation that begins with it (user decision 2026-12-31). */
  onInvited?: (code: string) => void;
  /** A guest's view: no top bar, room for the Collaborate strip (`CollaborateStrip`, the shell's footer). */
  guest?: boolean;
  /** Guests, where the profile is private. */
  onLogin?: () => void;
  onAccess?: () => void;
}) {
  const q = useProfile(username);
  const go = useGo();
  const share = useShareProfile();
  const [places, setPlaces] = useState(false);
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
  if (q.isPending) return <SkeletonProfile />;
  if (q.isError) {
    const why = whyHidden(q.error);
    return why ? <HiddenProfile why={why} onHome={() => go('/')} onLogin={onLogin} onAccess={onAccess} /> : (
      <div className="mx-auto max-w-6xl p-5 pt-safe md:px-8 md:pt-12">
        <Banner>{errorMessage(q.error)}</Banner>
      </div>
    );
  }
  const p = q.data;
  const workTitle = p.type === 'brand' ? t('profile.active') : t('profile.work');
  // About comes first; without words of their own the page opens on the other tab, and with nothing at all visitors have no tabs (user decision 2026-12-26).
  const tab = chosen ?? (p.about_first ? 'about' : 'work');
  const tabs = p.about !== null || (p.is_me && onWriteAbout);
  const work = (
      <div className="flex flex-col gap-10">
        <Work key={p.username} username={p.username} title={workTitle} items={p.items} pages={p.pages} onOpen={(it) => onOpenItem({ code: it.code, past: it.collaboration, mine: p.is_me })} />
        {/* A brand's own three blocks (user decision 2026-12-30). */}
        {p.past?.items.length ? <Work key={`${p.username}-past`} username={p.username} list="past" title={t('profile.work')} items={p.past.items} pages={p.past.pages} onOpen={(it) => onOpenItem({ code: it.code, past: it.collaboration, mine: p.is_me })} /> : null}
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
          p.is_me && onEdit && me.data?.access !== 'staff' ? (
            <>
              {/* Nobody else sees a brand's page before it is approved. */}
              <Button size="bar" variant="secondary" onClick={onEdit}>{t('profile.edit')}</Button>
              {me.data?.brand_waiting ? null : <BarButton icon="more" label={t('report.more')} onClick={() => setTrust('more')} />}
            </>
          ) : !p.is_me ? (
            <>
              {p.can_invite ? <Button size="bar" onClick={() => setInviting(true)}>{t('profile.invite')}</Button> : null}
              {p.saved !== null ? <SaveButton size="lg" username={p.username} name={p.name} saved={p.saved} brand={p.type === 'brand'} /> : null}
              <BarButton icon="more" label={t('report.more')} onClick={() => setTrust('more')} />
            </>
          ) : undefined
        }
        hero={
          <ProfileTop
            p={p}
            guest={guest}
            onPlaces={() => setPlaces(true)}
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
              options={[{ value: 'about', label: t('profile.about') }, { value: 'work', label: t(p.type === 'brand' ? 'profile.collaborate' : 'profile.collaborations') }]}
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
          <QuietLink onClick={() => setTrust('report')}>{t('report.profile', { name: p.name })}</QuietLink>
        ) : null}
      </div>
      {p.photos.length ? <PhotoGallery open={photos === 'large'} onOpenChange={(on) => setPhotos(on ? 'large' : null)} photos={p.photos} start={slides.index} name={p.name} /> : null}
      {p.is_me ? <OwnPhotoSheet open={photos === 'ask'} onOpenChange={(on) => setPhotos(on ? 'ask' : null)} onView={() => setPhotos('large')} onChange={() => onEdit?.()} /> : null}
      {p.can_invite ? <InviteSheet open={inviting} onOpenChange={setInviting} username={p.username} name={p.name} onInvited={onInvited} /> : null}
      {p.locations ? <PlacesSheet open={places} onOpenChange={setPlaces} name={p.name} places={p.locations.places} /> : null}
      <MoreSheet
        open={trust === 'more'}
        onOpenChange={(on) => setTrust(on ? 'more' : null)}
        name={p.name}
        share={() => { setTrust(null); share(p); }}
        report={p.is_me ? undefined : { label: t('report.profile', { name: p.name }), onClick: () => setTrust('report') }}
        block={!p.is_me && me.data && me.data.account_type !== p.type ? () => setTrust('block') : undefined}
      />
      {!p.is_me ? (
        <>
          <ReportSheet open={trust === 'report'} onOpenChange={(on) => setTrust(on ? 'report' : null)} subject={{ kind: 'profile', username: p.username }} title={t('report.profile', { name: p.name })} name={p.name} />
          <BlockSheet open={trust === 'block'} onOpenChange={(on) => setTrust(on ? 'block' : null)} username={p.username} name={p.name} onBlocked={() => onBlocked?.()} onOpenBooking={(code) => onOpenBooking?.(code)} />
        </>
      ) : null}
    </div>
  );
}

/** The original "Offer" sheet: a brand picks one of its live invitations (and a date) for this creator. */
function InviteSheet({ open, onOpenChange, username, name, onInvited }: { onInvited?: (code: string) => void; open: boolean; onOpenChange: (o: boolean) => void; username: string; name: string }) {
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
              { onSuccess: (c) => { onOpenChange(false); toast.show(t('profile.invited')); onInvited?.(c.code); }, onError: (e) => (isPlanLimit(e) ? undefined : toast.show(errorMessage(e), 'error')) },
            )
          }
        >
          {t('profile.inviteSend')}
        </Button>
      }
    >
      <div className="flex flex-col gap-5">
        {isPlanLimit(invite.error) ? <Problem error={invite.error} /> : null}
        {list.isSuccess && items.length === 0 ? <Banner tone="warning">{t(me.data?.brand_waiting ? 'errors.brand_not_approved' : 'profile.noInvitations')}</Banner> : null}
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
              className="ch-chip tap rounded-md px-4 py-3 text-left font-display outline-focus focus-visible:outline-2"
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
                  className="ch-chip tap rounded-md px-4 py-3 text-left font-display text-sm outline-focus focus-visible:outline-2"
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
                  className="ch-chip ch-caps tap rounded-control px-4 py-2.5 text-2xs outline-focus focus-visible:outline-2"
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
            <Button variant="quiet" size="lg" onClick={() => { setAsking(false); onLogin(); }}>{t('profile.collaborateLogin')}</Button>
            <Button size="lg" onClick={() => onJoin(q.data.type === 'brand' ? 'influencer' : 'brand')}>{t('profile.collaborateJoin')}</Button>
          </div>
        }
      >
        <p className="text-fg-muted">{t(q.data.type === 'brand' ? 'profile.collaborateAsCreator' : 'profile.collaborateAsBrand')}</p>
      </Sheet>
    </>
  );
}
