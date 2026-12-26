import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Icon, ListRow, PageHeader, Sheet, Skeleton, Switch, TextField, useToast } from '@collabhub/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent, type ReactNode } from 'react';
import { useAccount, useUpdateAccount } from '../account/queries';
import { unwrap, useApi } from '../api';
import { errorMessage, fieldError } from '../errors';
import { formatRelative } from '../format';
import { useMe, useSendLoginCode } from '../session';
import { useBlocks, useUnblock } from '../trust/queries';

function useSignIns() {
  const api = useApi();
  return useQuery({ queryKey: ['sign-ins'], queryFn: async () => unwrap(await api.GET('/account/sign-ins')).data });
}

/** `null` ends every other one. */
function useEndSignIn() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (id: string | null) =>
      unwrap(id === null ? await api.DELETE('/account/sign-ins') : await api.DELETE('/account/sign-ins/{id}', { params: { path: { id } } })),
    onSettled: () => void qc.invalidateQueries({ queryKey: ['sign-ins'] }),
  });
}

function useSavePassword() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { current_password?: string; code?: string; password: string; password_confirmation: string }) => unwrap(await api.PUT('/account/password', { body })),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['account'] });
      void qc.invalidateQueries({ queryKey: ['sign-ins'] });
    },
  });
}

/** The member's data as a ZIP, saved by the browser like any download. */
function useDownload() {
  const api = useApi();
  return useMutation({
    mutationFn: async () => {
      const res = await api.GET('/account/export', { parseAs: 'blob' });
      const blob = unwrap(res as { data?: Blob; error?: unknown; response: Response });
      const name = /filename="?([^";]+)"?/.exec(res.response.headers.get('Content-Disposition') ?? '')?.[1] ?? 'data.zip';
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = name;
      document.body.append(a);
      a.click();
      a.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
    },
  });
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-2">
      <h2 className="ch-caps px-4 text-2xs text-fg-muted">{title}</h2>
      {children}
    </section>
  );
}

/** Privacy & security, for creators and brands (user decision 2026-12-25). Pausing and leaving stay in Your profile. */
export function PrivacyScreen({ onBack, onPage }: { onBack: () => void; onPage: (page: 'terms' | 'privacy') => void }) {
  const account = useAccount();
  const update = useUpdateAccount();
  const signIns = useSignIns();
  const end = useEndSignIn();
  const blocks = useBlocks();
  const unblock = useUnblock();
  const download = useDownload();
  const toast = useToast();
  const [changing, setChanging] = useState(false);
  const [round, setRound] = useState(0);
  const failed = (e: unknown) => toast.show(errorMessage(e), 'error');
  const hasPassword = account.data?.has_password ?? true;
  const others = signIns.data?.filter((s) => !s.current).length ?? 0;

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('privacy.eyebrow')} title={t('privacy.title')} onBack={onBack} backLabel={t('nav.settings')} />
      <div className="flex flex-col gap-8 px-5 md:px-8">
        {account.isError ? <Banner>{errorMessage(account.error)}</Banner> : null}

        <Section title={t('privacy.password')}>
          <Card tone="list" padding="none">
            <ListRow
              title={t(hasPassword ? 'privacy.change' : 'privacy.set')}
              leading={<Icon name="lock" size="sm" className="text-accent" />}
              trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />}
              onClick={account.data ? () => { setRound((n) => n + 1); setChanging(true); } : undefined}
            />
          </Card>
          <p className="px-4 text-sm text-fg-muted">{t(hasPassword ? 'privacy.passwordSet' : 'privacy.passwordNone')}</p>
        </Section>

        <Section title={t('privacy.devices')}>
          {signIns.isPending ? <Skeleton className="h-32 rounded-lg" /> : null}
          {signIns.isError ? <Banner>{errorMessage(signIns.error)}</Banner> : null}
          {signIns.data ? (
            <Card tone="list" padding="none">
              {signIns.data.map((s) => (
                <ListRow
                  key={s.id}
                  title={s.name}
                  subtitle={s.current ? t('privacy.here') : s.last_active_at ? t('privacy.active', { when: formatRelative(s.last_active_at) }) : undefined}
                  detail={s.ip ?? undefined}
                  leading={<Icon name={s.kind === 'app' ? 'phone' : 'globe'} size="sm" className={s.current ? 'text-accent' : 'text-fg-muted'} />}
                  trailing={
                    s.current ? undefined : (
                      <Button size="sm" variant="quiet" disabled={end.isPending} aria-label={t('privacy.endOne', { name: s.name })} onClick={() => end.mutate(s.id, { onSuccess: () => toast.show(t('privacy.ended')), onError: failed })}>
                        {t('privacy.end')}
                      </Button>
                    )
                  }
                />
              ))}
            </Card>
          ) : null}
          {others > 0 ? (
            <Button variant="secondary" className="mt-1 self-start" disabled={end.isPending} onClick={() => end.mutate(null, { onSuccess: () => toast.show(t('privacy.ended')), onError: failed })}>
              {t('privacy.endAll')}
            </Button>
          ) : null}
        </Section>

        <Section title={t('privacy.visibility')}>
          <Card tone="list" padding="none">
            <div className="flex items-center gap-4 px-4 py-3.5">
              <div className="min-w-0 flex-1">
                <p className="font-display text-base">{t('privacy.guests')}</p>
                <p className="mt-0.5 text-sm text-fg-muted">{t('privacy.guestsHint')}</p>
              </div>
              <Switch
                id="guests"
                label={t('privacy.guests')}
                checked={account.data?.guests_see_profile ?? true}
                disabled={!account.data || update.isPending}
                onCheckedChange={(on) => update.mutate({ guests_see_profile: on }, { onSuccess: () => toast.show(t('settings.saved')), onError: failed })}
              />
            </div>
          </Card>
        </Section>

        <Section title={t('privacy.blocked')}>
          {blocks.data?.length ? (
            <Card tone="list" padding="none">
              {blocks.data.map((b) => (
                <ListRow
                  key={b.username}
                  title={b.name}
                  subtitle={`@${b.username}`}
                  leading={<Avatar name={b.name} src={b.image_url ?? undefined} size="sm" />}
                  trailing={
                    <Button size="sm" variant="quiet" disabled={unblock.isPending} aria-label={t('privacy.unblockOne', { name: b.name })} onClick={() => unblock.mutate(b.username, { onSuccess: () => toast.show(t('privacy.unblocked', { name: b.name })), onError: failed })}>
                      {t('privacy.unblock')}
                    </Button>
                  }
                />
              ))}
            </Card>
          ) : blocks.isPending ? <Skeleton className="h-14 rounded-lg" /> : <p className="px-4 text-sm text-fg-muted">{t('privacy.noneBlocked')}</p>}
        </Section>

        <Section title={t('privacy.data')}>
          <Card tone="list" padding="none">
            <ListRow
              title={t(download.isPending ? 'privacy.preparing' : 'privacy.download')}
              leading={<Icon name="download" size="sm" className="text-accent" />}
              trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />}
              onClick={download.isPending ? undefined : () => download.mutate(undefined, { onError: failed })}
            />
          </Card>
          <p className="px-4 text-sm text-fg-muted">{t('privacy.downloadHint')}</p>
        </Section>

        <Section title={t('privacy.legal')}>
          <Card tone="list" padding="none">
            {(['terms', 'privacy'] as const).map((page) => (
              <ListRow key={page} title={t(`legal.${page}`)} leading={<Icon name="list" size="sm" className="text-accent" />} trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />} onClick={() => onPage(page)} />
            ))}
          </Card>
        </Section>
      </div>

      <Sheet open={changing} onOpenChange={setChanging} title={t(hasPassword ? 'privacy.change' : 'privacy.set')} closeLabel={t('common.close')}>
        <PasswordForm key={round} hasPassword={hasPassword} onSaved={() => { setChanging(false); toast.show(t('privacy.saved')); }} />
      </Sheet>
    </div>
  );
}

/** The current password, or a code from the member's email for who has none or doesn't know it. */
function PasswordForm({ hasPassword, onSaved }: { hasPassword: boolean; onSaved: () => void }) {
  const me = useMe();
  const email = me.data?.email ?? '';
  const save = useSavePassword();
  const send = useSendLoginCode();
  const [byCode, setByCode] = useState(!hasPassword);
  const [current, setCurrent] = useState('');
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const mismatch = confirm.length > 0 && password !== confirm;
  const wrong = (key: string) => fieldError(save.error, key);
  const known = ['current_password', 'code', 'password'].some((k) => wrong(k));

  const askCode = () => send.mutate({ email }, { onSuccess: () => setByCode(true) });
  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (password !== confirm) return;
    save.mutate({ ...(byCode ? { code } : { current_password: current }), password, password_confirmation: confirm }, { onSuccess: onSaved });
  };

  // Without a password the code goes out first.
  if (byCode && !send.isSuccess) {
    return (
      <div className="flex flex-col gap-5">
        <p className="text-fg-muted">{t('privacy.passwordNone')}</p>
        {send.error ? <Banner>{errorMessage(send.error)}</Banner> : null}
        <Button size="lg" disabled={send.isPending || !email} onClick={askCode}>{t('password.sendCode')}</Button>
      </div>
    );
  }

  return (
    <form onSubmit={submit} className="flex flex-col gap-5">
      {/* Rides along hidden, so password managers save the password for the right account. */}
      <input type="email" name="email" autoComplete="username" value={email} readOnly hidden />
      {byCode ? (
        <>
          <p className="text-sm text-fg-muted">{t('privacy.codeSent', { email })}</p>
          <TextField label={t('privacy.code')} icon="mail" inputMode="numeric" autoComplete="one-time-code" maxLength={6} required value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} error={wrong('code')} />
        </>
      ) : (
        <div className="flex flex-col gap-2">
          <TextField label={t('privacy.current')} icon="lock" type="password" autoComplete="current-password" required value={current} onChange={(e) => setCurrent(e.target.value)} error={wrong('current_password')} />
          <button type="button" disabled={send.isPending} onClick={askCode} className="self-start px-1 text-sm text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">{t('privacy.forgotCurrent')}</button>
        </div>
      )}
      <TextField label={t('password.new')} type="password" autoComplete="new-password" required value={password} onChange={(e) => setPassword(e.target.value)} error={wrong('password')} />
      <TextField label={t('password.confirm')} type="password" autoComplete="new-password" required value={confirm} onChange={(e) => setConfirm(e.target.value)} error={mismatch ? t('password.mismatch') : undefined} />
      {save.error && !known ? <Banner>{errorMessage(save.error)}</Banner> : null}
      <Button type="submit" size="lg" disabled={save.isPending || mismatch}>{t('privacy.save')}</Button>
    </form>
  );
}
