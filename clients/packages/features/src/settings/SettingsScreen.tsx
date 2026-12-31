import { t, type MessageKey } from '@collabhub/i18n';
import { AccentPicker, Card, Column, Columns, PageHeader, SegmentedControl, Switch, useTheme, useToast, type AppearanceMode } from '@collabhub/ui';
import { LanguageChips, hasLanguages } from '../language';
import { useMe } from '../session';
import { NoticeColumns, NoticeSwitches } from './NoticeSwitches';
import { usePush } from './push';
import { useSavePreferences } from './queries';

function Section({ title, aside, children }: { title: string; /** Over the columns of what is below. */ aside?: React.ReactNode; children: React.ReactNode }) {
  return (
    <section className="flex flex-col gap-2">
      <div className="flex items-end justify-between gap-3 px-4">
        <h2 className="ch-caps text-2xs text-fg-muted">{title}</h2>
        {aside}
      </div>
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

/** App Settings, as in the original app: appearance, accent colour, notifications (the member card has its own Card Settings). */
export function SettingsScreen({ onBack }: { onBack?: () => void }) {
  const me = useMe();
  const save = useSavePreferences();
  const toast = useToast();
  const { mode, setMode, setAppearance } = useTheme();
  const push = usePush(me.data?.push_key);
  const saved = { onSuccess: () => toast.show(t('settings.saved')), onError: () => toast.show(t('errors.unknown'), 'error') };
  // The look shows at once; when the account refuses it, it goes back to the account's.
  const look = {
    ...saved,
    onError: () => {
      saved.onError();
      if (me.data) setAppearance({ mode: me.data.theme_mode as AppearanceMode, accent: me.data.accent_color });
    },
  };

  const pickMode = (m: AppearanceMode) => {
    setMode(m);
    save.mutate({ theme_mode: m }, look);
  };
  const pushHint =
    push.state === 'ios-install' ? t('settings.pushIos') : push.state === 'unsupported' ? t('settings.pushUnsupported') : push.state === 'blocked' ? t('settings.pushBlocked') : t('settings.pushHint');

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('settings.eyebrow')} title={t('settings.title')} onBack={onBack} backLabel={t('common.back')} />
      <Columns className="px-5 md:px-8">
        <Column>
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
          </Card>
        </Section>

        <Section title={t('settings.accent')}>
          <Card tone="list" padding="none">
            <div className="p-4">
              <AccentPicker label={t('settings.accent')} nameOf={(name) => t(`accents.${name}` as MessageKey)} onPick={(name) => save.mutate({ accent_color: name }, look)} />
            </div>
          </Card>
        </Section>

        {/* The page is loaded anew as soon as the account says so (useAccountLanguage). */}
        {hasLanguages() ? (
          <Section title={t('settings.language')}>
            <Card tone="list" padding="none">
              <div className="p-4">
                <LanguageChips onPick={(language) => save.mutate({ language }, { onError: saved.onError })} />
              </div>
            </Card>
          </Section>
        ) : null}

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

        </Column>
        <Column>
        <Section title={t('settings.kinds')} aside={<NoticeColumns />}>
          <NoticeSwitches />
        </Section>
        </Column>
      </Columns>
    </div>
  );
}
