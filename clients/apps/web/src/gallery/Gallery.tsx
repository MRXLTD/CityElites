import { appName, t } from '@collabhub/i18n';
import {
  Avatar,
  Button,
  Card,
  EmptyState,
  Icon,
  iconPaths,
  ListRow,
  Pill,
  Progress,
  SegmentedControl,
  Sheet,
  Skeleton,
  Switch,
  TextField,
  TierBadge,
  useTheme,
  type IconName,
} from '@collabhub/ui';
import { useState, type ReactNode } from 'react';
import { SampleScreen } from './SampleScreen';

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-4">
      <h2 className="text-xs font-semibold uppercase tracking-widest text-fg-muted">{title}</h2>
      {children}
    </section>
  );
}

export function Gallery() {
  const { theme, themes, setTheme } = useTheme();
  const [view, setView] = useState('all');
  const [on, setOn] = useState(true);
  const [sheet, setSheet] = useState(false);

  return (
    <div className="bg-backdrop min-h-dvh">
      <main className="mx-auto flex max-w-6xl flex-col gap-10 px-5 py-8">
        <header className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <p className="text-xs font-semibold uppercase tracking-widest text-fg-muted">{appName()} UI kit</p>
            <h1 className="font-display text-4xl ch-head tracking-tight">Component gallery</h1>
          </div>
          <SegmentedControl
            label="Theme"
            value={theme.name}
            onValueChange={setTheme}
            options={themes.map((th) => ({ value: th.name, label: th.label }))}
          />
        </header>

        <div className="flex flex-col gap-10 lg:flex-row">
          <div className="flex flex-col gap-10 lg:min-w-0 lg:flex-1">
            <Section title="Buttons">
              <div className="flex flex-wrap items-center gap-3">
                <Button>Request a spot</Button>
                <Button variant="secondary">Decline</Button>
                <Button variant="quiet">Not now</Button>
                <Button size="sm">Small</Button>
                <Button disabled>Disabled</Button>
              </div>
            </Section>

            <Section title="Fields">
              <div className="grid gap-4 sm:grid-cols-2">
                <TextField label="Email" icon="mail" type="email" placeholder="you@studio.com" />
                <TextField label="Handle" icon="user" defaultValue="elena-v" hint="elena-v is available." />
                <TextField label="Password" icon="lock" type="password" error="Use at least 8 characters." />
              </div>
            </Section>

            <Section title="Selection">
              <div className="flex flex-wrap items-center gap-6">
                <SegmentedControl
                  label="View"
                  value={view}
                  onValueChange={setView}
                  options={[
                    { value: 'all', label: 'All' },
                    { value: 'pending', label: 'Pending' },
                    { value: 'accepted', label: 'Accepted' },
                  ]}
                />
                <div className="flex items-center gap-3 text-sm font-semibold">
                  <Switch id="push-switch" checked={on} onCheckedChange={setOn} label="Push notifications" />
                  <label htmlFor="push-switch">Push notifications</label>
                </div>
              </div>
            </Section>

            <Section title="Pills and tiers">
              <div className="flex flex-wrap items-center gap-3">
                <Pill>Neutral</Pill>
                <Pill tone="accent">Accent</Pill>
                <Pill tone="positive">Accepted</Pill>
                <Pill tone="negative">Declined</Pill>
                <Pill tone="warning">Pending</Pill>
                <TierBadge tier="member" label={t('tier.member')} />
                <TierBadge tier="insider" label={t('tier.insider')} />
                <TierBadge tier="club" label={t('tier.club')} />
                <TierBadge tier="city_elite" label={t('tier.city_elite')} />
              </div>
            </Section>

            <Section title="Cards and rows">
              <div className="grid gap-4 sm:grid-cols-3">
                <Card tone="solid">Solid card</Card>
                <Card tone="glass">Glass card</Card>
                <Card tone="raised">Raised card</Card>
              </div>
              <Card tone="solid" padding="none" className="divide-y divide-border">
                <ListRow title="Chef's tasting" subtitle="Maison Verde · Sat 5 Dec" leading={<Avatar name="Maison Verde" />} trailing={<Pill tone="positive">Accepted</Pill>} />
                <ListRow title="Suite weekend" subtitle="Aman Riga" leading={<Avatar name="Aman Riga" />} trailing={<Icon name="chevron" size="sm" />} onClick={() => undefined} />
              </Card>
            </Section>

            <Section title="Progress, loading and empty states">
              <div className="grid gap-4 sm:grid-cols-2">
                <Card className="flex flex-col gap-3">
                  <Progress value={75} label="Progress" />
                  <Skeleton className="h-4 w-2/3" />
                  <Skeleton className="h-4 w-1/2" />
                </Card>
                <Card padding="none">
                  <EmptyState icon="calendar" title="No bookings yet" body="Request an invitation and it appears here." />
                </Card>
              </div>
            </Section>

            <Section title="Sheet">
              <div>
                <Button variant="secondary" onClick={() => setSheet(true)}>
                  Open sheet
                </Button>
                <Sheet open={sheet} onOpenChange={setSheet} title="Choose a visit date" description="The brand confirms or suggests another day." closeLabel={t('common.close')}>
                  <div className="flex flex-col gap-4">
                    <TextField label="Date" icon="calendar" defaultValue="Sat 5 Dec" />
                    <Button size="lg">Propose date</Button>
                  </div>
                </Sheet>
              </div>
            </Section>

            <Section title="Icons">
              <div className="grid grid-cols-6 gap-3 sm:grid-cols-10">
                {(Object.keys(iconPaths) as IconName[]).map((n) => (
                  <span key={n} className="flex size-12 items-center justify-center rounded-md bg-surface text-fg ring-1 ring-border">
                    <Icon name={n} label={n} />
                  </span>
                ))}
              </div>
            </Section>
          </div>

          <aside aria-label="Sample screen" className="lg:w-96 lg:shrink-0">
            <SampleScreen />
          </aside>
        </div>
      </main>
    </div>
  );
}
