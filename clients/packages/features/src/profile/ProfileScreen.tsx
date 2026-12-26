import { t } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Button, EmptyState, Icon, Marquee, PageHeader, PhotoCard, Sheet, Skeleton, TextArea, useToast, cx } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { useUploadPhoto } from '../account/queries';
import { ApiFailure } from '../api';
import { errorMessage, isPlanLimit } from '../errors';
import { Problem } from '../Problem';
import { isTop } from '../standing';
import { audienceLine, countLine, formatDay, formatDays, formatSlot, replyShort, isPlatform, platformName, platformUrl, shortCount } from '../format';
import { useHouseInvitations } from '../house/queries';
import { SaveButton } from '../house/SaveButton';
import { PhotoPicker, type PhotoPickerHandle } from '../photo/PhotoPicker';
import { useMe } from '../session';
import { TripsSection } from '../trips/TripsSection';
import { BlockSheet } from '../trust/BlockSheet';
import { MoreSheet, ReportSheet } from '../trust/ReportSheet';
import { Pages } from './Pages';
import { useInvite, useProfile } from './queries';

/** A creator's or brand's public profile, as in the original /{username} page. No Back link (user decision 2026-12-25). */
export function ProfileScreen({
  username,
  onOpenItem,
  onEdit,
  onSettings,
  onResolved,
  onBlocked,
  onOpenBooking,
  guest,
}: {
  /** Your own profile is the Me tab: Settings opens the list (user decision 2026-12-19). */
  onSettings?: () => void;
  username: string;
  onOpenItem?: (code: string, type: 'influencer' | 'brand') => void;
  onEdit?: () => void;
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
  const list = useRef<HTMLHeadingElement>(null);
  const [inviting, setInviting] = useState(false);
  // Tapping the photo (user decision 2026-12-19): your own picks a new one, anyone else's opens it large.
  const [enlarged, setEnlarged] = useState(false);
  const me = useMe();
  const [trust, setTrust] = useState<'more' | 'report' | 'block' | null>(null);
  const picker = useRef<PhotoPickerHandle>(null);
  const upload = useUploadPhoto();
  const toast = useToast();
  const resolved = q.data?.username;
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
  const s = p.standing;

  return (
    <div className={cx('relative mx-auto max-w-6xl', guest ? 'pb-32' : 'pb-10')}>
      {/* The member's photo, blurred, from the very top of the screen (under the bar),
          fading into the page: no box around it (user decision 2026-12-18, as on iOS). */}
      <div aria-hidden="true" className="bar-bleed pointer-events-none absolute inset-x-0 top-0 h-96 overflow-hidden">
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
              {/* Phones only: beside the menu Settings is in it (user decision 2026-12-25). */}
              {onSettings ? <span className="md:hidden"><BarButton icon="gear" label={t('nav.settings')} onClick={onSettings} /></span> : null}
              <Button size="bar" variant="secondary" onClick={onEdit}>{t('profile.edit')}</Button>
            </>
          ) : !p.is_me ? (
            <>
              {p.can_invite ? <Button size="bar" onClick={() => setInviting(true)}>{t('profile.invite')}</Button> : null}
              {p.saved !== null ? <SaveButton size="lg" username={p.username} name={p.name} saved={p.saved} /> : null}
              <BarButton icon="more" label={t('report.more')} onClick={() => setTrust('more')} />
            </>
          ) : undefined
        }
        hero={
          <div className={cx('relative flex items-center gap-5 px-5 pt-2 md:gap-8 md:px-8', guest ? 'md:pt-6' : 'md:pt-0')}>
            <button
              type="button"
              aria-label={p.is_me ? t('profile.changePhoto') : t('profile.viewPhoto', { name: p.name })}
              disabled={!p.is_me && !p.image_url}
              onClick={() => (p.is_me ? picker.current?.open() : setEnlarged(true))}
              className="shrink-0 rounded-round outline-focus focus-visible:outline-2"
            >
              <Avatar name={p.name} src={p.image_url ?? undefined} size="lg" elite={isTop(s.badge)} className="shadow-lg" />
            </button>
            {p.is_me ? (
              <PhotoPicker
                ref={picker}
                kind="profile"
                onPicked={(file) => upload.mutateAsync(file).then(() => { void q.refetch(); toast.show(t('account.saved')); })}
              />
            ) : null}
            <div className="min-w-0 flex-1">
              <h1 className="font-display text-3xl ch-head leading-tight tracking-tight break-words text-fg md:text-5xl">{p.name}</h1>
              <p className="mt-1 truncate text-sm text-fg-muted md:text-base">@{p.username}</p>
              {p.place ? <p className="mt-0.5 text-sm text-fg-muted md:text-base">{p.place}</p> : null}
              {p.type === 'influencer' ? (
                <p className="mt-0.5 text-sm text-accent md:text-base">{audienceLine(p.audience ?? 0)}</p>
              ) : (
                <>
                  <p className="mt-0.5 text-sm text-accent md:text-base">{countLine(p.open_invitations ?? 0, 'profile.openOne', 'profile.openMany', 'profile.openNone')}</p>
                  {p.locations && p.locations.count > 1 ? (
                    <p className="mt-0.5 text-sm text-fg-muted">{countLine(p.locations.count, 'profile.locationsOne', 'profile.locationsMany')}</p>
                  ) : null}
                </>
              )}
              {/* Niches as one quiet line, not pills (user decision 2026-12-18: pills take too much room). */}
              {p.niches.length ? <p className="ch-caps mt-2 text-2xs text-fg-muted">{p.niches.join(' · ')}</p> : null}
            </div>
          </div>
        }
      />
      <div className="relative mt-8 flex flex-col gap-8 px-5 md:px-8">
        {/* One row, like the audience: status in words (never a score), the count, a reply bound. */}
        <ul aria-label={t('standing.title')} className="flex border-t border-border pt-4">
          {[
            // Brands have none while brand statuses are off (user decision 2026-12-23).
            ...(s.label ? [{ label: t('standing.title'), value: s.label, seal: isTop(s.badge) }] : []),
            // A brand's stars, from three ratings on (user decision 2026-12-25).
            ...(p.type === 'brand' ? [{ label: t('rating.brand'), value: p.rating?.label ?? t('rating.brandNew'), seal: false }] : []),
            { label: t('standing.collaborations'), value: s.completed.toLocaleString('en-GB'), seal: false },
            { label: t('standing.replies'), value: replyShort(p.reply_minutes), seal: false },
          ].map((x) => (
            <li key={x.label} className="flex min-w-0 flex-1 flex-col items-center gap-2 text-center">
              <span className="ch-caps text-2xs text-fg-muted">{x.label}</span>
              {/* Only City Elite stands out: accent with the logo's crown (user decision 2026-12-23). */}
              <span className={`flex items-center gap-1.5 font-display text-xl leading-none tracking-tight ${x.seal ? 'text-accent' : 'text-fg'}`}>
                {x.seal ? <Icon name="logo" size="sm" /> : null}
                {x.value}
              </span>
            </li>
          ))}
        </ul>

        {p.type === 'influencer' && p.socials.length ? <AudienceRow socials={p.socials as Social[]} /> : null}

        {/* Where they are going (user decision 2026-12-25); on your own page to add to. */}
        {p.type === 'influencer' && (p.is_me || p.trips?.length) ? (
          <section className="flex flex-col gap-3">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('trips.title')}</h2>
            {p.is_me ? (
              <>
                <p className="text-sm text-fg-muted">{t('trips.hint')}</p>
                <TripsSection />
              </>
            ) : (
              <ul className="flex flex-wrap gap-2">
                {p.trips?.map((x) => (
                  <li key={x.id} className="flex items-center gap-3 rounded-lg bg-surface px-4 py-3 ring-1 ring-border">
                    <Icon name="pin" size="sm" className="text-accent" />
                    <span className="flex flex-col">
                      <span className="font-display text-base">{x.country ? `${x.city}, ${x.country}` : x.city}</span>
                      <span className="text-sm text-fg-muted">{formatDays(x.starts_on, x.ends_on)}</span>
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </section>
        ) : null}

        {p.bio ? (
          <section className="flex flex-col gap-2">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('profile.about')}</h2>
            <p className="text-base leading-relaxed text-fg-muted">{p.bio}</p>
          </section>
        ) : null}

        <section className="flex flex-col gap-4">
          <h2 ref={list} className="scroll-mt-20 font-display text-2xl ch-head tracking-tight">{p.type === 'brand' ? t('profile.active') : t('profile.work')}</h2>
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
              label={p.type === 'brand' ? t('profile.active') : t('profile.work')}
              page={page}
              pages={p.pages}
              onPage={(n) => {
                setPage(n);
                list.current?.scrollIntoView({ block: 'start' });
              }}
            />
          ) : null}
        </section>
        {guest ? (
          <button type="button" onClick={() => setTrust('report')} className="self-start text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
            {t('report.profile', { name: p.name })}
          </button>
        ) : null}
      </div>
      <Sheet open={enlarged} onOpenChange={setEnlarged} title={p.name} closeLabel={t('common.close')}>
        {p.image_url ? <img src={p.image_url} alt={t('profile.viewPhoto', { name: p.name })} className="mx-auto aspect-square w-full max-w-md rounded-round object-cover" /> : null}
      </Sheet>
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

type Social = { platform: string; username: string; followers: number; proven: boolean };

/** A creator's audience: every platform side by side, its icon over the count (rounded, see shortCount). */
function AudienceRow({ socials }: { socials: Social[] }) {
  return (
    <section aria-label={t('standing.audience')} className="flex flex-col gap-3 border-t border-border pt-4">
      <span className="ch-caps text-2xs text-fg-muted">{t('standing.audience')}</span>
      <ul className="flex">
        {socials.map((x) => {
          const url = platformUrl(x.platform, x.username);
          const label = [t('profile.socialLabel', { platform: platformName(x.platform), handle: x.username, count: shortCount(x.followers) }), x.proven ? t('profile.proven') : ''].filter(Boolean).join('. ');
          const body = (
            <>
              <span className="relative flex">
                {isPlatform(x.platform) ? <Icon name={x.platform} className="text-fg-muted" /> : <span className="ch-caps text-2xs text-fg-muted">{x.platform}</span>}
                {/* They have shown that the account is theirs (user decision 2026-12-25). */}
                {x.proven ? (
                  <span title={t('profile.proven')} className="absolute -bottom-1 -right-2 flex size-3.5 items-center justify-center rounded-round bg-accent text-action-fg ring-2 ring-bg">
                    <Icon name="check" size="xs" />
                  </span>
                ) : null}
              </span>
              <span className="font-display text-xl leading-none tracking-tight text-fg">{shortCount(x.followers)}</span>
            </>
          );
          return (
            <li key={x.platform} className="flex min-w-0 flex-1 justify-center">
              {url ? (
                <a href={url} target="_blank" rel="noopener noreferrer" aria-label={label} className="flex flex-col items-center gap-2 outline-focus hover:text-accent focus-visible:outline-2">
                  {body}
                </a>
              ) : (
                <span aria-label={label} className="flex flex-col items-center gap-2">{body}</span>
              )}
            </li>
          );
        })}
      </ul>
    </section>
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
 * me/us" on the marquee video, a full-width strip flush to the bottom edge. A
 * creator's leads brands to join, a brand's leads creators to apply.
 */
export function CollaborateStrip({ username, onCollaborate }: { username: string; onCollaborate: (type: 'influencer' | 'brand') => void }) {
  const q = useProfile(username);
  if (!q.data) return null;
  const label = q.data.type === 'brand' ? t('profile.collaborateUs') : t('profile.collaborateMe');
  return (
    <button type="button" onClick={() => onCollaborate(q.data.type)} className="tap flex h-14 w-full items-center overflow-hidden outline-focus focus-visible:outline-2">
      <span className="sr-only">{label}</span>
      <Marquee className="w-full" items={[label]} videoSrc="/gfx/video/landing-strip.mp4" />
    </button>
  );
}
