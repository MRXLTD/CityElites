import { t } from '@collabhub/i18n';
import { Banner, Button, TextArea } from '@collabhub/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { useLogout, useMe } from '../session';
import { AuthHeading, AuthPage } from './AuthPage';

/**
 * All a suspended member sees, whatever address they open (user decisions
 * 2026-12-25): "Card deactivated" (a brand's membership), Log out and Get
 * support, in that order. No Inbox: what they write is answered by email. Once
 * the team lets them back in, the app opens by itself.
 */
export function SuspendedScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const api = useApi();
  const qc = useQueryClient();
  const me = useMe();
  const logout = useLogout();
  const [step, setStep] = useState<'page' | 'write' | 'sent'>('page');
  const [message, setMessage] = useState('');
  const form = useRef<HTMLFormElement>(null);
  const email = me.data?.email ?? '';
  const send = useMutation({ mutationFn: async () => unwrap(await api.POST('/support/suspended', { body: { message: message.trim() } })) });

  useEffect(() => {
    const id = window.setInterval(() => void qc.invalidateQueries({ queryKey: ['me'] }), 60_000);
    return () => window.clearInterval(id);
  }, [qc]);

  useEffect(() => {
    if (step === 'write') form.current?.querySelector('textarea')?.focus();
  }, [step]);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    send.mutate(undefined, {
      onSuccess: () => {
        setMessage('');
        setStep('sent');
      },
    });
  };

  return (
    <AuthPage logo={false}>
      {step === 'write' ? (
        <form key="write" ref={form} onSubmit={submit} className="ch-step-in flex flex-col gap-8">
          <AuthHeading title={t('suspended.support')}>{t('suspended.supportBody', { email })}</AuthHeading>
          {send.error ? <Banner>{errorMessage(send.error)}</Banner> : null}
          <TextArea label={t('suspended.message')} value={message} onChange={(e) => setMessage(e.target.value)} rows={6} required minLength={10} maxLength={4000} />
          <div className="flex flex-col gap-3">
            <Button type="submit" size="lg" disabled={send.isPending || message.trim().length < 10}>{t('suspended.send')}</Button>
            <Button type="button" size="lg" variant="secondary" arrow={false} onClick={() => setStep('page')}>{t('suspended.back')}</Button>
          </div>
        </form>
      ) : step === 'sent' ? (
        <div key="sent" className="ch-step-in flex flex-col gap-8">
          <AuthHeading title={t('suspended.sentTitle')}>{t('suspended.sentBody', { email })}</AuthHeading>
          <Button size="lg" variant="secondary" arrow={false} onClick={() => setStep('page')}>{t('suspended.done')}</Button>
        </div>
      ) : (
        <div key="page" className="ch-step-in flex flex-col gap-8">
          <AuthHeading title={t(me.data?.account_type === 'brand' ? 'suspended.brand' : 'suspended.creator')}>{t('suspended.body')}</AuthHeading>
          <div className="flex flex-col gap-3">
            <Button size="lg" disabled={logout.isPending} onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}>{t('auth.logout')}</Button>
            <Button size="lg" variant="secondary" arrow={false} onClick={() => setStep('write')}>{t('suspended.support')}</Button>
          </div>
        </div>
      )}
    </AuthPage>
  );
}
