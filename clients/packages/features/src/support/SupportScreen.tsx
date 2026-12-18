import { t } from '@collabhub/i18n';
import { Banner, Button, Card, PageHeader, TextArea } from '@collabhub/ui';
import { useMutation } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { useMe } from '../session';

/**
 * Me → Support (user decision 2026-12-18): the member describes the problem
 * and sends it; it reaches the team (Admin → Messages and the support inbox)
 * and the answer comes back by email.
 */
export function SupportScreen({ onBack }: { onBack: () => void }) {
  const api = useApi();
  const me = useMe();
  const [message, setMessage] = useState('');
  const send = useMutation({ mutationFn: async (text: string) => unwrap(await api.POST('/support', { body: { message: text } })) });

  const submit = (e: FormEvent) => {
    e.preventDefault();
    send.mutate(message.trim());
  };

  return (
    <div className="mx-auto max-w-3xl pb-10">
      <PageHeader title={t('support.title')} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col gap-6 px-4 md:px-8">
        {send.isSuccess ? (
          <Card className="flex flex-col gap-3">
            <p className="font-display text-2xl ch-head">{t('support.sentTitle')}</p>
            <p className="text-fg-muted">{t('support.sentBody', { email: me.data?.email ?? '' })}</p>
            <Button className="self-start" variant="secondary" arrow={false} onClick={onBack}>{t('common.back')}</Button>
          </Card>
        ) : (
          <form onSubmit={submit} className="flex flex-col gap-4">
            <p className="text-fg-muted">{t('support.intro', { email: me.data?.email ?? '' })}</p>
            {send.isError ? <Banner>{errorMessage(send.error)}</Banner> : null}
            <TextArea label={t('support.message')} value={message} onChange={(e) => setMessage(e.target.value)} rows={8} required minLength={10} maxLength={4000} />
            <Button type="submit" size="lg" disabled={send.isPending || message.trim().length < 10}>
              {t('support.send')}
            </Button>
          </form>
        )}
      </div>
    </div>
  );
}
