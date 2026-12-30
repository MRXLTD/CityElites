import { appName, t } from '@collabhub/i18n';
import {
  Avatar,
  Button,
  Card,
  Checkbox,
  EmptyState,
  FilterChips,
  Icon,
  iconPaths,
  ListRow,
  PhotoCard,
  Pill,
  QuietLink,
  RedCount,
  SegmentedControl,
  Sheet,
  Skeleton,
  Switch,
  TextField,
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
  const [ticked, setTicked] = useState(true);
  const [chip, setChip] = useState('all');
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
                <Checkbox checked={ticked} onCheckedChange={setTicked} label="Reminders: Email" />
                <Checkbox checked={!ticked} onCheckedChange={(v) => setTicked(!v)} label="Reminders: Push" />
                <RedCount count={3} label="3 new" />
                <QuietLink onClick={() => undefined}>Log out</QuietLink>
              </div>
              <FilterChips
                label="Which conversations"
                value={chip}
                onValueChange={setChip}
                options={[
                  { value: 'all', label: 'All' },
                  { value: 'unread', label: 'Unread' },
                  { value: 'past', label: 'Past' },
                ]}
              />
            </Section>

            <Section title="Pills and photos">
              <div className="flex flex-wrap items-center gap-3">
                <Pill>Neutral</Pill>
                <Pill tone="accent">Accent</Pill>
                <Pill tone="positive">Accepted</Pill>
                <Pill tone="negative">Declined</Pill>
                <Pill tone="warning">Pending</Pill>
              </div>
              <div className="flex flex-wrap items-end gap-4">
                <Avatar name="Elena Vitola" size="sm" />
                <Avatar name="Elena Vitola" size="sm" elite />
                <Avatar name="Elena Vitola" elite />
                <Avatar name="Elena Vitola" size="lg" elite />
              </div>
            </Section>

            <Section title="Photo cards">
              <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                <PhotoCard shape="large" className="col-span-2 sm:col-span-1" eyebrow="Maison Verde · 1.2 km" title="Chef's tasting" tag="Instant" tagIcon="time" facts={[{ icon: 'calendar', text: '05.12.2026' }, { icon: 'users', text: 'You plus 1' }]} onClick={() => undefined} />
                <PhotoCard shape="large" className="col-span-2 sm:col-span-1" eyebrow="Maison Verde" title="Suite weekend" tag="Requested" tagState="warning" facts={[{ icon: 'calendar', text: '05.12.2026' }]} onClick={() => undefined} />
                <PhotoCard shape="small" eyebrow="Aman Riga" title="Sunday brunch" facts={[{ icon: 'calendar', text: 'From 05.12.2026' }]} onClick={() => undefined} />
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

            <Section title="Loading and empty states">
              <div className="grid gap-4 sm:grid-cols-2">
                <Card className="flex flex-col gap-3">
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
