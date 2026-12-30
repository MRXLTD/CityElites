import { t } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Button, Card, Columns, Icon, ListRow, PageHeader, Pill, Sheet, TextField, useToast, SkeletonRows } from '@collabhub/ui';
import { useState, type FormEvent, type ReactNode } from 'react';
import { errorMessage, fieldError } from '../errors';
import { formatRelative } from '../format';
import { UpgradeCard } from '../plans/UpgradeCard';
import { Problem } from '../Problem';
import { useMe } from '../session';
import { useAssign, useInvite, useRemoveFromTeam, useResendInvite, useTeam, useWithdrawInvite, type TeamInvite, type TeamMember } from '../team/queries';
import { PlacePicker, type Places } from './PlacePicker';
import { useLocations } from './queries';

type Place = { id: number; label: string };

const EVERYWHERE: Places = { all: true, ids: [] };
/** What the server takes: null for every location. */
const chosen = (p: Places) => (p.all ? null : p.ids);

/**
 * Settings → Manage team (user decision 2026-12-25): who works for the brand,
 * invited by email, each with a login of their own and the same access. Their
 * locations decide which visits they hear about.
 */
export function TeamScreen({ onBack, onLeave }: { onBack: () => void; onLeave: () => void }) {
  const team = useTeam();
  const locations = useLocations();
  const [inviting, setInviting] = useState(false);
  const [member, setMember] = useState<TeamMember | null>(null);
  const [invite, setInvite] = useState<TeamInvite | null>(null);
  const places = locations.data?.data ?? [];
  const several = places.length > 1;
  const where = (w: { all_locations: boolean; places: string[] }) => (several ? (w.all_locations ? t('team.everywhere') : w.places.join(', ')) : undefined);
  const chevron = <Icon name="chevron" size="sm" className="text-fg-muted" />;

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader
        eyebrow={t('team.eyebrow')}
        title={t('team.title')}
        onBack={onBack}
        backLabel={t('common.back')}
        actions={team.data ? <BarButton icon="plus" accent label={t('team.invite')} onClick={() => setInviting(true)} /> : undefined}
      />
      <div className="flex flex-col gap-6 px-5 md:px-8">
        <p className="max-w-2xl text-fg-muted">{t(several ? 'team.body' : 'team.bodyOne')}</p>
        {team.isPending ? <SkeletonRows count={3} title /> : null}
        {team.isError ? <Banner>{errorMessage(team.error)}</Banner> : null}

        <Columns>
        {team.data ? (
          <Section title={t('team.yours')}>
            {team.data.members.map((m) => (
              <ListRow
                key={m.id}
                title={m.name}
                subtitle={m.email}
                detail={where(m)}
                tag={m.you ? <Pill tone="accent">{t('team.you')}</Pill> : m.main ? <Pill>{t('team.main')}</Pill> : undefined}
                leading={<Avatar name={m.name} size="sm" />}
                trailing={chevron}
                onClick={() => setMember(m)}
              />
            ))}
          </Section>
        ) : null}

        {team.data && team.data.invites.length > 0 ? (
          <Section title={t('team.invited')}>
            {team.data.invites.map((i) => (
              <ListRow
                key={i.id}
                title={i.email}
                subtitle={i.expired ? t('team.expired') : t('team.sentOn', { when: formatRelative(i.sent_at) })}
                detail={where(i)}
                leading={<Icon name="mail" size="sm" className="text-accent" />}
                trailing={chevron}
                onClick={() => setInvite(i)}
              />
            ))}
          </Section>
        ) : null}
        <UpgradeCard feature="team" shape="row" />
        </Columns>
      </div>

      <InviteSheet open={inviting} places={places} onClose={() => setInviting(false)} />
      <MemberSheet key={`m${member?.id ?? 0}`} member={member} places={places} onClose={() => setMember(null)} onLeave={onLeave} />
      <InvitedSheet key={`i${invite?.id ?? 0}`} invite={invite} onClose={() => setInvite(null)} />
    </div>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-3">
      <h2 className="ch-caps text-xs text-fg-muted">{title}</h2>
      <Card tone="list" padding="none">{children}</Card>
    </section>
  );
}

function Where({ label, hint, places, value, onChange }: { label: string; hint: string; places: Place[]; value: Places; onChange: (v: Places) => void }) {
  if (places.length < 2) return null;
  return (
    <div className="flex flex-col gap-3">
      <p className="ch-caps text-2xs text-fg-muted">{label}</p>
      <PlacePicker locations={places} value={value} onChange={onChange} />
      <p className="text-sm text-fg-muted">{hint}</p>
    </div>
  );
}

function InviteSheet({ open, places, onClose }: { open: boolean; places: Place[]; onClose: () => void }) {
  const invite = useInvite();
  const toast = useToast();
  const [email, setEmail] = useState('');
  const [where, setWhere] = useState<Places>(EVERYWHERE);
  const wrong = fieldError(invite.error, 'email');
  const close = () => {
    invite.reset();
    setEmail('');
    setWhere(EVERYWHERE);
    onClose();
  };
  const send = (e: FormEvent) => {
    e.preventDefault();
    const to = email.trim();
    if (!to || invite.isPending) return;
    invite.mutate(
      { email: to, places: chosen(where) },
      {
        onSuccess: () => {
          toast.show(t('team.sent', { email: to }));
          close();
        },
      },
    );
  };
  return (
    <Sheet open={open} onOpenChange={(on) => (on ? undefined : close())} title={t('team.inviteTitle')} closeLabel={t('common.close')}>
      <form onSubmit={send} className="flex flex-col gap-6">
        <p className="text-fg-muted">{t('team.inviteBody')}</p>
        <TextField label={t('team.email')} icon="mail" type="email" autoComplete="off" required value={email} onChange={(e) => setEmail(e.target.value)} error={wrong} />
        <Where label={t('team.where')} hint={t('team.whereHint')} places={places} value={where} onChange={setWhere} />
        {invite.error && !wrong ? <Problem error={invite.error} /> : null}
        <Button type="submit" size="lg" disabled={!email.trim() || invite.isPending}>{t('team.send')}</Button>
      </form>
    </Sheet>
  );
}

/** One of the team: where they work, and out again. Whoever opened the brand stays; you leave by yourself. */
function MemberSheet({ member: m, places, onClose, onLeave }: { member: TeamMember | null; places: Place[]; onClose: () => void; onLeave: () => void }) {
  const me = useMe();
  const assign = useAssign();
  const remove = useRemoveFromTeam();
  const toast = useToast();
  const [where, setWhere] = useState<Places>(m && !m.all_locations ? { all: false, ids: m.location_ids } : EVERYWHERE);
  const [asking, setAsking] = useState(false);
  if (!m) return null;
  const saved = { onSuccess: () => { toast.show(t('team.saved')); onClose(); } };

  return (
    <Sheet open onOpenChange={(on) => (on ? undefined : onClose())} title={asking ? t('team.removeTitle', { name: m.name }) : m.name} description={asking ? undefined : m.email} closeLabel={t('common.close')}>
      {asking ? (
        <div className="flex flex-col gap-5">
          <p className="text-fg-muted">{t('team.removeBody', { brand: me.data?.display_name ?? '' })}</p>
          {remove.error ? <Banner>{errorMessage(remove.error)}</Banner> : null}
          <div className="flex flex-wrap gap-3 [&>button]:grow">
            <Button disabled={remove.isPending} onClick={() => remove.mutate(m.id, { onSuccess: () => { toast.show(t('team.removed', { name: m.name })); onClose(); } })}>{t('team.removeDo')}</Button>
            <Button variant="secondary" onClick={() => setAsking(false)}>{t('team.keep')}</Button>
          </div>
        </div>
      ) : (
        <div className="flex flex-col gap-6">
          {m.last_active_at ? <p className="text-sm text-fg-muted">{t('team.lastSeen', { when: formatRelative(m.last_active_at) })}</p> : null}
          <Where label={t(m.you ? 'team.whereYou' : 'team.where')} hint={t(m.you ? 'team.whereYouHint' : 'team.whereHint')} places={places} value={where} onChange={setWhere} />
          {assign.error ? <Banner>{errorMessage(assign.error)}</Banner> : null}
          <div className="flex flex-wrap gap-3 [&>button]:grow">
            {places.length > 1 ? <Button disabled={assign.isPending} onClick={() => assign.mutate({ seat: m.id, places: chosen(where) }, saved)}>{t('team.save')}</Button> : null}
            {m.main ? null : <Button variant="secondary" arrow={false} onClick={() => (m.you ? onLeave() : setAsking(true))}>{t(m.you ? 'team.leaveRow' : 'team.remove')}</Button>}
          </div>
        </div>
      )}
    </Sheet>
  );
}

function InvitedSheet({ invite: i, onClose }: { invite: TeamInvite | null; onClose: () => void }) {
  const again = useResendInvite();
  const withdraw = useWithdrawInvite();
  const toast = useToast();
  if (!i) return null;
  const busy = again.isPending || withdraw.isPending;
  const error = again.error ?? withdraw.error;
  const then = (said: string) => ({ onSuccess: () => { toast.show(said); onClose(); } });
  return (
    <Sheet open onOpenChange={(on) => (on ? undefined : onClose())} title={i.email} description={i.expired ? t('team.expired') : t('team.sentOn', { when: formatRelative(i.sent_at) })} closeLabel={t('common.close')}>
      <div className="flex flex-col gap-5">
        {error ? <Banner>{errorMessage(error)}</Banner> : null}
        <div className="flex flex-wrap gap-3 [&>button]:grow">
          <Button disabled={busy} onClick={() => again.mutate(i.id, then(t('team.sent', { email: i.email })))}>{t('team.again')}</Button>
          <Button variant="secondary" disabled={busy} onClick={() => withdraw.mutate(i.id, then(t('team.withdrawn')))}>{t('team.withdraw')}</Button>
        </div>
      </div>
    </Sheet>
  );
}
