import { t } from '@collabhub/i18n';
import { Avatar, Button, Card, PageHeader, SegmentedControl, useTheme } from '@collabhub/ui';
import { useLogout, useMe } from '../session';

export function MeScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const me = useMe();
  const logout = useLogout();
  const { theme, themes, setTheme } = useTheme();

  return (
    <div className="mx-auto max-w-xl pb-8">
      <PageHeader title={t('me.title')} />
      <div className="flex flex-col gap-5 px-5">
        {me.data ? (
          <Card className="flex items-center gap-4">
            <Avatar name={me.data.name} size="lg" />
            <div className="min-w-0">
              <p className="truncate font-display text-xl font-bold">{me.data.name}</p>
              <p className="truncate text-sm text-fg-muted">{me.data.email}</p>
            </div>
          </Card>
        ) : null}
        <section className="flex flex-col gap-3">
          <h2 className="text-xs font-semibold uppercase tracking-widest text-fg-muted">{t('me.theme')}</h2>
          <div className="overflow-x-auto">
            <SegmentedControl
              label={t('me.theme')}
              value={theme.name}
              onValueChange={setTheme}
              options={themes.filter((th) => th.name !== 'studio').map((th) => ({ value: th.name, label: th.label }))}
            />
          </div>
        </section>
        <Button variant="secondary" onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })} disabled={logout.isPending}>
          {t('auth.logout')}
        </Button>
      </div>
    </div>
  );
}
