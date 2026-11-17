import { t } from '@collabhub/i18n';
import { Avatar, Button, Card, EmptyState, Icon, ListRow, MemberCard, Pill, Progress, type IconName } from '@collabhub/ui';

/**
 * A composed screen, built only from the UI kit and the translation catalogue.
 * Switch the theme and this whole screen restyles with no code change: that is
 * the acceptance test for the modular skeleton.
 */
const nav: { icon: IconName; label: string; current?: boolean }[] = [
  { icon: 'home', label: t('nav.home'), current: true },
  { icon: 'compass', label: t('nav.discover') },
  { icon: 'ticket', label: t('nav.bookings') },
  { icon: 'chat', label: t('nav.inbox') },
  { icon: 'user', label: t('nav.me') },
];

export function SampleScreen() {
  return (
    <div className="bg-backdrop relative mx-auto flex w-full max-w-sm flex-col gap-5 overflow-hidden rounded-xl bg-bg p-5 pb-24 ring-1 ring-border-strong">
      <header className="flex items-center justify-between">
        <span className="font-display text-lg font-extrabold">CollabHub</span>
        <span className="flex size-10 items-center justify-center rounded-pill bg-surface text-fg ring-1 ring-border">
          <Icon name="bell" size="sm" label={t('nav.inbox')} />
        </span>
      </header>
      <h2 className="font-display text-4xl font-extrabold leading-none tracking-tight">{t('home.greeting', { name: 'Elena' })}</h2>
      <MemberCard
        name="Elena V."
        memberNumber="No. 0412"
        tier="insider"
        tierLabel={t('tier.insider')}
        memberLabel={t('home.memberLabel')}
        scoreLabel={t('home.scoreLabel')}
        score={94}
        detail={t('home.scoreDetail', { visits: 12 })}
      />
      <Card tone="solid" padding="md" className="flex flex-col gap-3">
        <div className="flex items-center justify-between text-sm font-semibold">
          <span>3 visits to Icon</span>
          <span className="text-fg-muted">9 / 12</span>
        </div>
        <Progress value={75} label="Progress to Icon" />
      </Card>
      <section className="flex flex-col gap-2">
        <h3 className="font-display text-lg font-bold">{t('home.nextVisit')}</h3>
        <Card tone="glass" padding="none">
          <ListRow
            title="Taste Café Riga"
            subtitle="Dinner for two"
            leading={<Avatar name="Taste Cafe" size="sm" />}
            trailing={<Button size="sm">{t('home.showPass')}</Button>}
          />
        </Card>
      </section>
      <section className="flex flex-col gap-2">
        <div className="flex items-center justify-between">
          <h3 className="font-display text-lg font-bold">{t('home.invitations')}</h3>
          <Pill tone="accent">2</Pill>
        </div>
        <Card tone="raised" padding="none">
          <EmptyState icon="star" title={t('home.emptyTitle')} body={t('home.emptyBody')} />
        </Card>
      </section>
      <nav aria-label="Primary" className="glass absolute inset-x-3 bottom-3 flex justify-between rounded-pill p-2 ring-1 ring-border-strong">
        {nav.map((n) => (
          <span
            key={n.label}
            aria-current={n.current ? 'page' : undefined}
            className={
              n.current
                ? 'flex h-11 flex-1 items-center justify-center rounded-pill bg-fg text-bg'
                : 'flex h-11 flex-1 items-center justify-center rounded-pill text-fg-muted'
            }
          >
            <Icon name={n.icon} label={n.label} />
          </span>
        ))}
      </nav>
    </div>
  );
}
