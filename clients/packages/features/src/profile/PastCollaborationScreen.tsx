import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Column, Columns, Icon, PageHeader, SkeletonDetail, usePhone, useWide } from '@collabhub/ui';
import { useQuery } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { audienceLine, formatDay } from '../format';
import { HiddenProfile, whyHidden } from './HiddenProfile';
import { PhotoCardTop, usePhotoTop, type PhotoTopProps } from '../photo/PhotoTop';

/**
 * A past collaboration as everybody may see it, guests too (user decision 2026-12-30,
 * picture 10): what it was, who hosted it and who made the content. Its two sides are
 * sent to their own page about it.
 */
export function PastCollaborationScreen({ code, onBack, onProfile, onInvitations, onMine, onHome, onLogin, onAccess }: { onHome: () => void; /** Guests, where one of its two sides is private. */ onLogin?: () => void; onAccess?: () => void; code: string; onBack: () => void; onProfile: (username: string) => void; /** The brand's open invitations: on its profile. */ onInvitations: (username: string) => void; onMine: () => void }) {
  const api = useApi();
  const query = useQuery({ queryKey: ['past', code], queryFn: async () => unwrap(await api.GET('/past/{collaboration}', { params: { path: { collaboration: code } } })) });
  const phone = usePhone();
  const wide = useWide();
  const c = query.data;
  const top: PhotoTopProps = { eyebrow: c?.brand.name, facts: c ? [...(c.date ? [{ icon: 'calendar' as const, text: formatDay(c.date) }] : []), ...(c.brand.city ? [{ icon: 'pin' as const, text: c.brand.city }] : [])] : [], images: c?.images ?? [], title: c?.title ?? '', detail: c ? [c.date ? formatDay(c.date) : null, c.brand.city].filter(Boolean).join(' · ') : null };
  const { photo, hero } = usePhotoTop(top);
  const why = whyHidden(query.error);
  if (why) return <HiddenProfile why={why} onHome={onHome} onLogin={onLogin} onAccess={onAccess} />;
  if (query.isError) return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader title={t('bookings.titles.past')} onBack={onBack} backLabel={t('common.back')} />
      <div className="px-5 md:px-8"><Banner tone="neutral">{errorMessage(query.error)}</Banner></div>
    </div>
  );
  if (!c) return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader loading title={t('app.loading')} onBack={onBack} backLabel={t('common.back')} />
      <div className="px-5 md:px-8"><SkeletonDetail /></div>
    </div>
  );
  const who = (label: string, p: typeof c.brand, line: string) => (
    <button type="button" onClick={() => onProfile(p.username)} className="tap flex w-full items-center gap-4 rounded-lg bg-surface p-4 text-left ring-1 ring-border outline-focus transition-colors transition-base hover:bg-surface-raised focus-visible:outline-2">
      <Avatar name={p.name} src={p.image_url ?? undefined} elite={p.elite} />
      <span className="min-w-0 flex-1">
        <span className="ch-caps block text-2xs text-fg-muted">{label}</span>
        <span className="block truncate font-display text-lg">{p.name}</span>
        <span className="block truncate text-sm text-fg-muted">{line}</span>
      </span>
      <Icon name="chevron" size="sm" className="text-fg-muted" />
    </button>
  );
  const people = (
    <>
      {who(t('past.hostedBy'), c.brand, [c.brand.status, c.brand.city].filter(Boolean).join(' · '))}
      {who(t('past.createdBy'), c.creator, [c.creator.status, c.creator.audience === null ? null : audienceLine(c.creator.audience)].filter(Boolean).join(' · '))}
      {c.mine ? <Button size="lg" onClick={onMine}>{t('inbox.openBooking')}</Button> : c.open_invitations ? <Button size="lg" onClick={() => onInvitations(c.brand.username)}>{t('past.openInvitations', { brand: c.brand.name })}</Button> : null}
    </>
  );
  const about = c.description || c.niches.length ? (
    <section className="flex flex-col gap-3">
      <h2 className="font-display text-xl ch-head tracking-tight">{t('facts.about')}</h2>
      {c.description ? <p className="leading-relaxed whitespace-pre-line text-fg-muted">{c.description}</p> : null}
      {c.niches.length ? <p className="ch-caps text-2xs text-fg-muted">{c.niches.join(' · ')}</p> : null}
    </section>
  ) : null;
  return (
    <div className="relative mx-auto max-w-6xl pb-10">
      {photo}
      <PageHeader title={c.title} onBack={onBack} backLabel={t('common.back')} hero={phone ? hero : <span aria-hidden="true" />} />
      {wide ? (
        <Columns layout="aside" gap="close" className="relative px-8">
          <Column><PhotoCardTop {...top} />{about}</Column>
          <Column place="aside">{people}</Column>
        </Columns>
      ) : (
        <div className="relative flex flex-col gap-4 px-5 md:px-8">
          {phone ? null : <PhotoCardTop {...top} />}
          {people}
          {about}
        </div>
      )}
    </div>
  );
}
