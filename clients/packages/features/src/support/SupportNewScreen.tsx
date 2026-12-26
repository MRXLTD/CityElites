import { t } from '@collabhub/i18n';
import { Banner, Button, Icon, PageHeader, TextArea } from '@collabhub/ui';
import { useRef, useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { useOpenTicket } from './queries';
import { useSupportName } from './name';

/**
 * Settings → Member support (brands: Support): only for asking something new
 * (user decision 2026-12-26). The conversation, and every earlier one, is in the Inbox.
 */
export function SupportNewScreen({ onBack, onOpened }: { onBack: () => void; onOpened: (code: string) => void }) {
  const supportName = useSupportName();
  const me = useMe();
  const open = useOpenTicket();
  const [body, setBody] = useState('');
  const [attachment, setAttachment] = useState<File | null>(null);
  const picker = useRef<HTMLInputElement>(null);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    open.mutate({ body, attachment }, { onSuccess: (thread) => onOpened(thread.code) });
  };

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('support.eyebrow')} title={supportName} onBack={onBack} backLabel={t('nav.settings')} />
      <form onSubmit={submit} className="flex flex-col gap-4 px-5 md:px-8">
        <p className="text-fg-muted">{me.data?.email ? t('support.intro', { email: me.data.email }) : t('support.introNoEmail')}</p>
        {open.isError ? <Banner>{errorMessage(open.error)}</Banner> : null}
        <TextArea label={t('support.message')} value={body} onChange={(e) => setBody(e.target.value)} rows={8} required minLength={10} maxLength={4000} />
        <input
          ref={picker}
          type="file"
          className="sr-only"
          aria-label={t('support.attach')}
          accept="image/jpeg,image/png,image/webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip"
          onChange={(e) => setAttachment(e.target.files?.[0] ?? null)}
        />
        {attachment ? (
          <div className="flex items-center justify-between gap-3 rounded-md bg-surface px-4 py-2 text-sm ring-1 ring-border">
            <span className="min-w-0 truncate">{t('inbox.attached')}: {attachment.name}</span>
            <button type="button" onClick={() => { setAttachment(null); if (picker.current) picker.current.value = ''; }} aria-label={t('inbox.removeAttachment')} className="text-fg-muted outline-focus focus-visible:outline-2">
              <Icon name="close" size="sm" />
            </button>
          </div>
        ) : (
          <Button type="button" variant="secondary" arrow={false} className="self-start" onClick={() => picker.current?.click()}>
            {t('support.attach')}
          </Button>
        )}
        <Button type="submit" size="lg" disabled={open.isPending || body.trim().length < 10}>
          {t('support.send')}
        </Button>
      </form>
    </div>
  );
}
