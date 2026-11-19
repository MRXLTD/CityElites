import { t } from '@collabhub/i18n';
import { AccentPicker, Card, CardFinishPicker, PageHeader, SegmentedControl, Skeleton, Switch, useTheme, useToast, type AppearanceMode } from '@collabhub/ui';
import { MemberCardView } from '../card/MemberCardView';
import { useCard } from '../card/queries';
import { useMe } from '../session';
import { usePush } from './push';
import { useSavePreferences } from './queries';

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="flex flex-col gap-2">
      <h2 className="ch-caps px-4 text-2xs text-fg-muted">{title}</h2>
      {children}
    </section>
  );
}

function Row({ title, hint, control }: { title: string; hint?: string; control: React.ReactNode }) {
  return (
    <div className="flex items-center gap-4 px-4 py-3.5">
      <div className="min-w-0 flex-1">
        <p className="font-display text-base text-fg">{title}</p>
        {hint ? <p className="mt-0.5 text-sm text-fg-muted">{hint}</p> : null}
      </div>
      {control}
    </div>
  );
}

type Shimmer = 'sheen' | 'holo' | 'glitter' | 'matte';

/** The member card's finish and shimmer, with a live preview. */
function CardSection({ finish, shimmer, onSave }: { finish: string; shimmer: string; onSave: (body: { card_finish?: string; card_shimmer?: Shimmer }) => void }) {
  const card = useCard();
  return (
    <Section title={t('settings.card')}>
      <Card tone="list" padding="none">
        <div className="flex flex-col gap-5 p-4">
          <div className="mx-auto w-full max-w-xs">
            {card.data ? <MemberCardView compact card={card.data} finish={finish} shimmer={shimmer} /> : <Skeleton className="aspect-card w-full rounded-xl" />}
          </div>
          <div>
            <p className="mb-3 font-display text-base">{t('settings.cardFinish')}</p>
            <CardFinishPicker label={t('settings.cardFinish')} value={finish} onChange={(name) => onSave({ card_finish: name })} />
          </div>
          <div>
            <p className="mb-3 font-display text-base">{t('settings.cardShimmer')}</p>
            <SegmentedControl<Shimmer>
              block
              label={t('settings.cardShimmer')}
              value={shimmer as Shimmer}
              onValueChange={(v) => onSave({ card_shimmer: v })}
              options={[
                { value: 'sheen', label: t('settings.shimmerSheen') },
                { value: 'holo', label: t('settings.shimmerHolo') },
                { value: 'glitter', label: t('settings.shimmerGlitter') },
                { value: 'matte', label: t('settings.shimmerMatte') },
              ]}
            />
          </div>
        </div>
      </Card>
    </Section>
  );
}

/** App Settings, as in the original app: appearance, accent colour, member card, notifications. */
export function SettingsScreen({ onBack }: { onBack?: () => void }) {
  const me = useMe();
  const save = useSavePreferences();
  const toast = useToast();
  const { mode, setMode, theme } = useTheme();
  const push = usePush(me.data?.push_key);
  const saved = { onSuccess: () => toast.show(t('settings.saved')), onError: () => toast.show(t('errors.unknown'), 'error') };

  const pickMode = (m: AppearanceMode) => {
    setMode(m);
    save.mutate({ theme_mode: m }, saved);
  };
  const pushHint =
    push.state === 'ios-install' ? t('settings.pushIos') : push.state === 'unsupported' ? t('settings.pushUnsupported') : push.state === 'blocked' ? t('settings.pushBlocked') : t('settings.pushHint');

  return (
    <div className="mx-auto max-w-2xl pb-10">
      <PageHeader title={t('settings.title')} onBack={onBack} backLabel={onBack ? t('me.title') : undefined} />
      <div className="flex flex-col gap-8 px-4 md:px-8">
        <Section title={t('settings.appearance')}>
          <Card tone="list" padding="none">
            <div className="px-4 py-4">
              <p className="mb-3 font-display text-base">{t('settings.theme')}</p>
              <SegmentedControl
                block
                label={t('settings.theme')}
                value={mode}
                onValueChange={pickMode}
                options={[
                  { value: 'auto', label: t('settings.auto'), icon: 'contrast' },
                  { value: 'light', label: t('settings.light'), icon: 'sun' },
                  { value: 'dark', label: t('settings.dark'), icon: 'moon' },
                ]}
              />
            </div>
            <Row
              title={t('settings.darkMode')}
              hint={t('settings.darkModeHint')}
              control={<Switch id="dark-mode" label={t('settings.darkMode')} checked={theme.colorScheme === 'dark'} onCheckedChange={(on) => pickMode(on ? 'dark' : 'light')} />}
            />
          </Card>
        </Section>

        <Section title={t('settings.accent')}>
          <Card tone="list" padding="none">
            <div className="p-4">
              <AccentPicker label={t('settings.accent')} onPick={(name) => save.mutate({ accent_color: name }, saved)} />
            </div>
          </Card>
        </Section>

        {me.data?.account_type === 'influencer' ? <CardSection finish={me.data.card_finish} shimmer={me.data.card_shimmer} onSave={(body) => save.mutate(body, saved)} /> : null}

        <Section title={t('settings.notifications')}>
          <Card tone="list" padding="none">
            <Row
              title={t('settings.push')}
              hint={pushHint}
              control={
                <Switch
                  id="push"
                  label={t('settings.push')}
                  checked={push.state === 'on'}
                  disabled={!['on', 'off'].includes(push.state)}
                  onCheckedChange={(on) =>
                    void (on ? push.enable() : push.disable()).then(() => toast.show(on ? t('settings.pushOn') : t('settings.pushOff'), 'info'))
                  }
                />
              }
            />
            <Row
              title={t('settings.sound')}
              hint={t('settings.soundHint')}
              control={
                <Switch
                  id="sound"
                  label={t('settings.sound')}
                  checked={me.data?.notification_sound_enabled ?? true}
                  onCheckedChange={(on) => save.mutate({ notification_sound_enabled: on }, saved)}
                />
              }
            />
          </Card>
        </Section>
      </div>
    </div>
  );
}
