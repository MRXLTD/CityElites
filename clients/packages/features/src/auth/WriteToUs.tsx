import { t } from '@collabhub/i18n';
import { Banner, Button, TextArea } from '@collabhub/ui';
import { useMutation } from '@tanstack/react-query';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { AuthHeading } from './AuthPage';

/** Get support for whoever has no app to write from (shut out, or not set up yet). Without an Inbox the answer comes by email. */
export function WriteToUs({ onClose }: { onClose: () => void }) {
  const api = useApi();
  const me = useMe();
  const [message, setMessage] = useState('');
  const form = useRef<HTMLFormElement>(null);
  const email = me.data?.email ?? '';
  const send = useMutation({ mutationFn: async () => unwrap(await api.POST('/support/suspended', { body: { message: message.trim() } })) });

  useEffect(() => {
    form.current?.querySelector('textarea')?.focus();
  }, []);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    send.mutate();
  };

  return send.isSuccess ? (
    <div key="sent" className="ch-step-in flex flex-col gap-8">
      <AuthHeading title={t('suspended.sentTitle')}>{t('suspended.sentBody', { email })}</AuthHeading>
      <Button size="lg" variant="secondary" arrow={false} onClick={onClose}>{t('suspended.done')}</Button>
    </div>
  ) : (
    <form key="write" ref={form} onSubmit={submit} className="ch-step-in flex flex-col gap-8">
      <AuthHeading title={t('suspended.support')}>{t('suspended.supportBody', { email })}</AuthHeading>
      {send.error ? <Banner>{errorMessage(send.error)}</Banner> : null}
      <TextArea label={t('suspended.message')} value={message} onChange={(e) => setMessage(e.target.value)} rows={6} required minLength={10} maxLength={4000} />
      <div className="flex flex-col gap-3">
        <Button type="submit" size="lg" arrow={false} disabled={send.isPending || message.trim().length < 10}>{t('suspended.send')}</Button>
        <Button type="button" size="lg" variant="secondary" arrow={false} onClick={onClose}>{t('suspended.back')}</Button>
      </div>
    </form>
  );
}
