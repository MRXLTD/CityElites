import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Icon, PageHeader, PhotoCard, Pill, Sheet, Skeleton, Statement, TextArea, useToast, cx } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { audienceLine, collaborationsLine, countLine, formatDay, formatSlot, replyLine, isPlatform, platformName, shortCount, standingLine } from '../format';
import { StandingSeal } from '../standing';
import { useHouseInvitations } from '../house/queries';
import { useInvite, useProfile } from './queries';

/** A creator's or brand's public profile, as in the original /{username} page. */
export function ProfileScreen({
  username,
  onBack,
  onOpenItem,
  onEdit,
  onResolved,
}: {
  username: string;
  onBack: () => void;
  onOpenItem?: (code: string, type: 'influencer' | 'brand') => void;
  onEdit?: () => void;
  /** Opened by a member code (a scanned card): called with the real username so the address can show it. */
  onResolved?: (username: string) => void;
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
    <div className="mx-auto max-w-4xl pb-10">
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
          // The member's own photo, blurred, sets the profile card apart from the rest of the page.
          <div className="relative mx-4 overflow-hidden rounded-xl ring-1 ring-border md:mx-8">
            {p.image_url ? <img src={p.image_url} alt="" aria-hidden="true" className="absolute inset-0 size-full scale-150 object-cover opacity-80 blur-lg" /> : null}
            <div className="absolute inset-0 bg-bg/65" aria-hidden="true" />
            <div className="relative flex items-start gap-4 p-4 md:gap-6 md:p-6">
              <Avatar name={p.name} src={p.image_url ?? undefined} size="lg" className="shadow-lg" />
              <div className="min-w-0 flex-1">
                <h1 className="font-display text-3xl ch-head leading-tight tracking-tight break-words text-fg md:text-5xl">{p.name}</h1>
                <p className="ch-caps mt-1 truncate text-xs text-accent">@{p.username}</p>
                {p.place ? <p className="mt-2 text-sm text-fg-muted md:text-base">{p.place}</p> : null}
                {/* Creators: their audience and where it is. Brands: their places and what is open now. */}
                {p.type === 'influencer' && p.audience ? (
                  <div className="mt-2">
                    <p className="font-display text-base text-fg md:text-lg">{audienceLine(p.audience)}</p>
                    {p.socials.length ? (
                      <ul className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-fg-muted">
                        {(p.socials as { platform: string; followers: number }[]).map((x) => (
                          <li key={x.platform} className="flex items-center gap-1.5">
                            {isPlatform(x.platform) ? <Icon name={x.platform} size="sm" label={platformName(x.platform)} /> : <span>{x.platform}</span>}
                            <span className="font-display">{shortCount(x.followers)}</span>
                          </li>
                        ))}
                      </ul>
                    ) : null}
                  </div>
                ) : null}
                {p.type === 'brand' ? (
                  <div className="mt-2">
                    <p className="font-display text-base text-fg md:text-lg">
                      {countLine(p.open_invitations ?? 0, 'profile.openOne', 'profile.openMany', 'profile.openNone')}
                    </p>
                    {p.locations && p.locations.count > 1 ? (
                      <p className="ch-caps mt-0.5 text-2xs text-fg-muted">{countLine(p.locations.count, 'profile.locationsOne', 'profile.locationsMany')}</p>
                    ) : null}
                  </div>
                ) : null}
                {s.badge ? (
                  <span className="mt-2 inline-flex">
                    <StandingSeal badge={s.badge} />
                  </span>
                ) : null}
                {p.niches.length ? (
                  <div className="mt-3 flex flex-wrap gap-1.5 md:gap-2">
                    {p.niches.map((n) => (
                      <Pill key={n}>{n}</Pill>
                    ))}
                  </div>
                ) : null}
              </div>
            </div>
          </div>
        }
      />
      <div className="mt-8 flex flex-col gap-8 px-4 md:px-8">
        {/* Standing in words: members never see a score or a percentage. */}
        <div className="grid gap-x-8 gap-y-5 md:grid-cols-3">
          <Statement label={t('standing.title')} value={standingLine(s.badge?.tier, s.rated)} mark={s.badge ? <Icon name="seal" size="sm" className="text-accent" /> : undefined} />
          <Statement label={t('standing.collaborations')} value={collaborationsLine(s.completed)} />
          <Statement label={t('standing.replies')} value={replyLine(p.reply_minutes)} />
        </div>

        {p.bio ? (
          <section className="flex flex-col gap-2">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('profile.about')}</h2>
            <p className="text-base leading-relaxed text-fg-muted">{p.bio}</p>
          </section>
        ) : null}

        {p.type === 'influencer' && p.socials.length ? (
          <section className="flex flex-col gap-3">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('profile.socials')}</h2>
            <Card tone="list" padding="none">
              {(p.socials as { platform: string; username: string; followers: number }[]).map((x) => (
                <div key={x.platform} className="flex items-center justify-between gap-4 px-4 py-3.5">
                  {isPlatform(x.platform) ? <Icon name={x.platform} label={platformName(x.platform)} className="text-fg-muted" /> : <span className="ch-caps text-2xs text-fg-muted">{x.platform}</span>}
                  <span className="min-w-0 flex-1 truncate font-display">@{x.username}</span>
                  <span className="font-display text-accent">{x.followers.toLocaleString('en-GB')}</span>
                </div>
              ))}
            </Card>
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
    </div>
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
                  className={cx('ch-caps tap rounded-pill px-4 py-2.5 text-2xs outline-focus ring-1 focus-visible:outline-2', where === l.id ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border')}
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
