import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Icon, Marquee, PageHeader, PhotoCard, Sheet, Skeleton, TextArea, useToast, cx } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { errorMessage } from '../errors';
import { audienceLine, countLine, formatDay, formatSlot, replyShort, isPlatform, platformName, platformUrl, shortCount, standingLine } from '../format';
import { useHouseInvitations } from '../house/queries';
import { useInvite, useProfile } from './queries';

/** A creator's or brand's public profile, as in the original /{username} page. */
export function ProfileScreen({
  username,
  onBack,
  onOpenItem,
  onEdit,
  onResolved,
  onCollaborate,
}: {
  username: string;
  onBack: () => void;
  onOpenItem?: (code: string, type: 'influencer' | 'brand') => void;
  onEdit?: () => void;
  /** Opened by a member code (a scanned card): called with the real username so the address can show it. */
  onResolved?: (username: string) => void;
  /** Guests: the sticky "Collaborate with me/us" bar on the marquee video (user decision 2026-12-18). */
  onCollaborate?: (type: 'influencer' | 'brand') => void;
}) {
  const q = useProfile(username);
  const [inviting, setInviting] = useState(false);
  const resolved = q.data?.username;
  useEffect(() => {
    if (resolved && resolved !== username && onResolved) onResolved(resolved);
  }, [resolved, username, onResolved]);
  if (q.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (q.isError) return <div className="p-5"><Banner>{errorMessage(q.error)}</Banner></div>;
  const p = q.data;
  const s = p.standing;

  return (
    <div className={cx('relative mx-auto max-w-5xl', onCollaborate ? 'pb-32' : 'pb-10')}>
      {/* The member's photo, blurred, from the very top of the screen (under the bar),
          fading into the page: no box around it (user decision 2026-12-18, as on iOS). */}
      <div aria-hidden="true" className="bar-bleed pointer-events-none absolute inset-x-0 top-0 h-96 overflow-hidden">
        {p.image_url ? <img src={p.image_url} alt="" className="absolute inset-0 size-full scale-150 object-cover opacity-80 blur-lg" /> : null}
        <div className="absolute inset-0 bg-bg/65" />
        <div className="absolute inset-x-0 bottom-0 h-1/2 bg-linear-to-t from-bg to-transparent" />
      </div>
      <PageHeader
        title={p.name}
        onBack={onBack}
        backLabel={t('common.back')}
        actions={
          p.is_me && onEdit ? (
            <Button size="bar" variant="secondary" onClick={onEdit}>{t('profile.edit')}</Button>
          ) : p.can_invite && !p.is_me ? (
            <Button size="bar" onClick={() => setInviting(true)}>{t('profile.invite')}</Button>
          ) : undefined
        }
        hero={
          <div className="relative flex items-center gap-5 px-5 pt-2 md:gap-8 md:px-8 md:pt-6">
            <Avatar name={p.name} src={p.image_url ?? undefined} size="lg" className="shadow-lg" />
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
      <div className="relative mt-8 flex flex-col gap-8 px-4 md:px-8">
        {/* One row, like the audience: status in words (never a score), the count, a reply bound. */}
        <ul aria-label={t('standing.title')} className="flex border-t border-border pt-4">
          {[
            { label: t('standing.title'), value: standingLine(s.badge?.tier, s.rated, s.status), seal: !!s.badge },
            { label: t('standing.collaborations'), value: s.completed.toLocaleString('en-GB'), seal: false },
            { label: t('standing.replies'), value: replyShort(p.reply_minutes), seal: false },
          ].map((x) => (
            <li key={x.label} className="flex min-w-0 flex-1 flex-col items-center gap-2 text-center">
              <span className="ch-caps text-2xs text-fg-muted">{x.label}</span>
              <span className="flex items-center gap-1.5 font-display text-xl leading-none tracking-tight text-fg">
                {x.seal ? <Icon name="seal" size="sm" className="text-accent" /> : null}
                {x.value}
              </span>
            </li>
          ))}
        </ul>

        {p.type === 'influencer' && p.socials.length ? <AudienceRow socials={p.socials as Social[]} /> : null}

        {p.bio ? (
          <section className="flex flex-col gap-2">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('profile.about')}</h2>
            <p className="text-base leading-relaxed text-fg-muted">{p.bio}</p>
          </section>
        ) : null}

        <section className="flex flex-col gap-4">
          <h2 className="font-display text-2xl ch-head tracking-tight">{p.type === 'brand' ? t('profile.active') : t('profile.work')}</h2>
          {p.items.length === 0 ? <p className="text-sm text-fg-muted">{t('profile.empty')}</p> : null}
          <div className="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3">
            {p.items.map((it) => (
              <PhotoCard
                key={`${it.id}-${it.date}`}
                src={it.cover_url}
                title={it.title}
                eyebrow={it.subtitle}
                meta={it.date ? <span>{formatDay(it.date)}</span> : undefined}
                onClick={onOpenItem && p.type === 'brand' ? () => onOpenItem(it.code, p.type) : undefined}
              />
            ))}
          </div>
        </section>
      </div>
      {p.can_invite ? <InviteSheet open={inviting} onOpenChange={setInviting} username={p.username} name={p.name} /> : null}
      {/* In a portal: the page transition's transform would trap `fixed`. On
          phones it sits above the tab bar, left of the Log in button. */}
      {onCollaborate
        ? createPortal(
            <button
              type="button"
              onClick={() => onCollaborate(p.type)}
              className="tap bottom-tabbar fixed right-20 left-3 z-20 mb-3 flex h-14 items-center overflow-hidden rounded-round outline-focus focus-visible:outline-2 md:right-8 md:bottom-8 md:left-32 md:mb-0 lg:left-72"
            >
              <span className="sr-only">{p.type === 'brand' ? t('profile.collaborateUs') : t('profile.collaborateMe')}</span>
              <Marquee items={[p.type === 'brand' ? t('profile.collaborateUs') : t('profile.collaborateMe')]} videoSrc="/gfx/video/landing-strip.mp4" />
            </button>,
            document.body,
          )
        : null}
    </div>
  );
}

type Social = { platform: string; username: string; followers: number };

/** A creator's audience: every platform side by side, its icon over the count (rounded, see shortCount). */
function AudienceRow({ socials }: { socials: Social[] }) {
  return (
    <section aria-label={t('standing.audience')} className="flex flex-col gap-3 border-t border-border pt-4">
      <span className="ch-caps text-2xs text-fg-muted">{t('standing.audience')}</span>
      <ul className="flex">
        {socials.map((x) => {
          const url = platformUrl(x.platform, x.username);
          const label = t('profile.socialLabel', { platform: platformName(x.platform), handle: x.username, count: shortCount(x.followers) });
          const body = (
            <>
              {isPlatform(x.platform) ? <Icon name={x.platform} className="text-fg-muted" /> : <span className="ch-caps text-2xs text-fg-muted">{x.platform}</span>}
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
              { onSuccess: () => { onOpenChange(false); toast.show(t('profile.invited')); }, onError: (e) => toast.show(errorMessage(e), 'error') },
            )
          }
        >
          {t('profile.inviteSend')}
        </Button>
      }
    >
      <div className="flex flex-col gap-5">
        {list.isSuccess && items.length === 0 ? <Banner tone="accent">{t('profile.noInvitations')}</Banner> : null}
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
                  {l.city ?? l.address}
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
