import { t } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Button, Card, Column, Columns, FactTile, Icon, ListRow, NumberTile, PageHeader, Pill, QuietLink, Sheet, SkeletonDetail, Statement, Switch, useToast, usePhone } from '@collabhub/ui';
import { useState } from 'react';
import { useCollaborations } from '../bookings/queries';
import { errorMessage } from '../errors';
import { audienceLine, countLine, datesLine, figure, slotLine, statusLabel, statusTone, whoseLine } from '../format';
import { rewardsLine } from '../rewards';
import { PhotoCardTop, usePhotoTop, type PhotoTopProps } from '../photo/PhotoTop';
import { Problem } from '../Problem';
import { isTop } from '../standing';
import { useInvite } from '../profile/queries';
import { UpgradeCard, useUpgrade } from '../plans/UpgradeCard';
import { PeopleToInvite } from './BuilderScreen';
import { useHouseInvitation, useSetStatus, useSuggestions } from './queries';

/** Who is coming, on this page: the rest is under Bookings. */
const COMING = 5;

/**
 * The invitation as its brand sees it (user decision 2026-12-30, picture 3B): what has
 * come of it first; what it says is behind Edit.
 */
export function HouseInvitationScreen({ code, onBack, onEdit, onRequests, onUpcoming, onBooking, onClub, onRepeat, onContent }: { code: string; onBack: () => void; onEdit: () => void; onRequests: () => void; onUpcoming: () => void; onBooking: (code: string) => void; onClub: () => void; onRepeat: () => void; onContent: () => void }) {
  const query = useHouseInvitation(code);
  const status = useSetStatus(code);
  const upcoming = useCollaborations('upcoming').data?.data ?? [];
  const phone = usePhone();
  const [more, setMore] = useState(false);
  const [inviting, setInviting] = useState(false);
  const i = query.data;
  const top: PhotoTopProps = {
    images: i?.images.map((x) => x.url) ?? [],
    eyebrow: whoseLine(null, i?.collaboration_type),
    title: i?.title ?? '',
    facts: i ? [{ icon: 'calendar', wide: true, text: datesLine(i.slots) ?? t('invitations.noDates') }, { icon: 'gift', text: rewardsLine(i.rewards) }] : [],
    tag: i ? <Pill state={i.status !== 'active' ? 'warning' : i.is_live ? 'positive' : 'neutral'}>{t(i.status !== 'active' ? 'invitations.paused' : i.is_live ? 'invitations.open' : 'invitations.ended')}</Pill> : null,
  };
  const { photo, hero } = usePhotoTop(top);

  if (query.isPending) return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader loading eyebrow={t('invitations.eyebrow')} title={t('app.loading')} onBack={onBack} backLabel={t('common.back')} />
      <div className="px-5 md:px-8"><SkeletonDetail /></div>
    </div>
  );
  if (query.isError) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;
  const inv = query.data;
  const live = inv.status === 'active';
  const coming = upcoming.filter((c) => c.offer.code === code);

  return (
    <div className="relative mx-auto max-w-6xl pb-10">
      {phone ? photo : null}
      <PageHeader
        eyebrow={t('invitations.eyebrow')}
        title={inv.title}
        hero={phone ? hero : <span aria-hidden="true" />}
        onBack={onBack}
        backLabel={t('common.back')}
        actions={
          <>
            {phone ? <BarButton icon="pencil" label={t('builder.edit')} onClick={onEdit} /> : <Button size="bar" variant="secondary" onClick={onEdit}>{t('builder.edit')}</Button>}
            <BarButton icon="more" label={t('report.more')} onClick={() => setMore(true)} />
          </>
        }
      />
      <Columns layout="aside" gap="close" className="relative px-5 md:px-8">
        <Column>
          {phone ? null : <PhotoCardTop {...top} />}
          {/* On phones the dates are off the photo (user decision 2026-12-30), and nowhere else on this page. */}
          {phone ? <FactTile icon="calendar" label={t('bookings.when')} value={datesLine(inv.slots) ?? t('invitations.noDates')} /> : null}
          <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
            <NumberTile icon="chat" value={inv.counts.requests} label={t('house.requestsTitle', { count: inv.counts.requests })} onClick={onRequests} />
            <NumberTile icon="calendar" value={inv.counts.booked} label={t('editor.booked', { count: inv.counts.booked })} onClick={onUpcoming} />
            <NumberTile wide={phone} icon="users" value={inv.reach?.eligible ?? 0} label={t('editor.eligible', { count: inv.reach?.eligible ?? 0 })} onClick={onEdit} />
          </div>
          <Results inv={inv} onContent={onContent} />
        </Column>

        <Column place="aside">
          {status.error ? <Problem error={status.error} /> : null}
          <Card padding="none" className="flex items-center justify-between gap-4 px-4 py-3.5">
            <label htmlFor="live-switch">{t('editor.openForRequests')}</label>
            <Switch id="live-switch" checked={live} onCheckedChange={(v) => status.mutate(v ? 'active' : 'inactive')} label={t('editor.openForRequests')} />
          </Card>
          {inv.is_live ? (
            <Button variant="secondary" onClick={() => setInviting(true)}>
              <Icon name="plus" size="sm" />
              {t('editor.inviteCreators')}
            </Button>
          ) : null}
          <section className="flex flex-col gap-3">
            <div className="flex items-baseline justify-between gap-4">
              <h2 className="font-display text-2xl ch-head tracking-tight">{t('editor.whoComes')}</h2>
              {coming.length > COMING ? <button type="button" onClick={onUpcoming} className="tap -my-2 py-2 text-sm text-fg-muted outline-focus hover:text-fg focus-visible:outline-2">{t('home.seeAll')}</button> : null}
            </div>
            {coming.length ? (
              <Card tone="list" padding="none">
                {coming.slice(0, COMING).map((c) => (
                  <ListRow
                    key={c.code}
                    title={c.creator.name ?? ''}
                    subtitle={c.slot ? slotLine(c.slot) : undefined}
                    leading={<Avatar size="sm" name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} elite={isTop(c.creator.badge)} />}
                    tag={<Pill state={statusTone(c.status)}>{statusLabel(c.status)}</Pill>}
                    onClick={() => onBooking(c.code)}
                  />
                ))}
              </Card>
            ) : <p className="text-sm text-fg-muted">{t('editor.nobodyYet')}</p>}
          </section>
        </Column>
        <Column place="rest"><QuietLink onClick={onRepeat}>{t('editor.publishAgain')}</QuietLink></Column>
      </Columns>

      <Sheet open={more} onOpenChange={setMore} title={inv.title} closeLabel={t('common.close')}>
        <Card tone="list" padding="none">
          <ListRow title={t('builder.edit')} leading={<Icon name="pencil" size="sm" className="text-accent" />} onClick={onEdit} />
          <ListRow title={t('editor.publishAgain')} leading={<Icon name="copy" size="sm" className="text-accent" />} onClick={onRepeat} />
        </Card>
      </Sheet>
      <InviteSheet code={code} open={inviting} onOpenChange={setInviting} onClub={onClub} />
    </div>
  );
}

/** What came of it, from being seen to the people it reached; part of the paid plans (user decision 2026-12-31). */
function Results({ inv, onContent }: { inv: NonNullable<ReturnType<typeof useHouseInvitation>['data']>; onContent: () => void }) {
  const r = inv.results;
  const gift = inv.collaboration_type === 'gift';
  const locked = useUpgrade('results');
  if (!r && !locked) return null;
  return (
    <section className="flex flex-col gap-4" aria-labelledby="results">
      <h2 id="results" className="font-display text-2xl ch-head tracking-tight">{t('results.title')}</h2>
      {r ? (
        <div className="grid gap-x-8 gap-y-5 sm:grid-cols-2">
          <Statement label={t('results.seen')} value={countLine(r.seen, 'results.creator', 'results.creators', 'results.nobody')} />
          <Statement label={t('results.requests')} value={r.requests ? figure(r.requests) : t('results.none')} />
          <Statement label={t(gift ? 'results.gifts' : inv.remote ? 'results.collaborations' : 'results.visits')} value={r.visits ? figure(r.visits) : t('results.none')} />
          <Statement label={t('results.audience')} value={r.audience > 0 ? audienceLine(r.audience) : t('results.none')} />
        </div>
      ) : <UpgradeCard feature="results" shape="row" />}
      {r && r.visits > 0 && ['review', 'advertisement'].includes(inv.collaboration_type) ? <Button variant="secondary" onClick={onContent}>{t('results.content')}</Button> : null}
    </section>
  );
}

/** Creators who fit, to tick and invite; everybody else is in The Club. */
function InviteSheet({ code, open, onOpenChange, onClub }: { code: string; open: boolean; onOpenChange: (open: boolean) => void; onClub: () => void }) {
  // What the plan leaves out shows what would open it, in place of an empty list.
  const none = useUpgrade('suggestions');
  const left = useUpgrade('invites');
  const suggested = useSuggestions(code, open && !none && !left);
  const invite = useInvite(code);
  const toast = useToast();
  const [chosen, setChosen] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const send = async () => {
    setBusy(true);
    try {
      for (const username of chosen) await invite.mutateAsync({ username });
      toast.show(t('profile.invited'));
      setChosen([]);
      onOpenChange(false);
    } catch (e) {
      toast.show(errorMessage(e), 'error');
    } finally {
      setBusy(false);
    }
  };
  return (
    <Sheet
      open={open}
      onOpenChange={onOpenChange}
      title={t('editor.inviteCreators')}
      description={t('editor.inviteFirstDate')}
      closeLabel={t('common.close')}
      footer={suggested.data?.length ? <Button size="lg" className="w-full" disabled={!chosen.length || busy} onClick={() => void send()}>{chosen.length ? t('editor.inviteCount', { count: chosen.length }) : t('profile.invite')}</Button> : undefined}
    >
      <div className="flex flex-col gap-5">
        {left ? <UpgradeCard feature="invites" shape="row" /> : none ? <UpgradeCard feature="suggestions" shape="row" /> : suggested.data?.length ? <PeopleToInvite people={suggested.data} chosen={chosen} onChange={setChosen} /> : suggested.isSuccess ? <p className="text-sm text-fg-muted">{t('editor.nobodyFits')}</p> : null}
        <QuietLink onClick={onClub}>{t('editor.moreInClub')}</QuietLink>
      </div>
    </Sheet>
  );
}
