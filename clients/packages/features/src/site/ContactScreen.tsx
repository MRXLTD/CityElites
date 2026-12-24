import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, Pill, SegmentedControl, TextArea, TextField } from '@collabhub/ui';
import { useMutation } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { PhotoHero } from './blocks';
import { SiteLayout, type SiteNav } from './SiteLayout';

type Topic = 'creator' | 'brand' | 'press' | 'other';
type Form = { name: string; email: string; company: string; message: string; website: string };

function useSendContact() {
  const api = useApi();
  return useMutation({
    mutationFn: async (body: Form & { topic: Topic }) => unwrap(await api.POST('/contact', { body })),
  });
}

/** /contact: one form, read by a person (Admin → Messages). */
export function ContactScreen(nav: SiteNav) {
  const me = useMe();
  const send = useSendContact();
  const [topic, setTopic] = useState<Topic>('creator');
  const [f, setF] = useState<Form>({ name: '', email: '', company: '', message: '', website: '' });
  const [sentTo, setSentTo] = useState<string | null>(null);
  const set = (k: keyof Form) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));
  // A signed-in member is linked by the server; their name and address are filled in once.
  const member = me.data;
  useEffect(() => {
    if (member) setF((x) => ({ ...x, name: x.name || member.name || '', email: x.email || member.email || '' }));
  }, [member]);
  const { name, email } = f;

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const body = { ...f, name, email, topic };
    send.mutate(body, {
      onSuccess: () => {
        setSentTo(email);
        setF((x) => ({ ...x, company: '', message: '', website: '' }));
      },
    });
  };

  const asks = [
    { q: t('site.contact.asideJoin'), cta: t('site.contact.asideJoinCta'), go: nav.onJoin, hide: !!me.data },
    { q: t('site.contact.asideMember'), cta: t('site.contact.asideMemberCta'), go: nav.onLogin, hide: !!me.data },
    { q: t('site.contact.asideHow'), cta: t('site.contact.asideHowCta'), go: () => nav.onNavigate('/how-it-works'), hide: false },
  ].filter((a) => !a.hide);

  return (
    <SiteLayout current="contact" nav={nav} cta={false}>
      <PhotoHero eyebrow={t('site.contact.eyebrow')} title={t('site.contact.title')} lead={t('site.contact.lead')} />

      <section className="mx-auto grid max-w-7xl gap-10 px-5 pb-20 md:px-8 lg:grid-cols-12">
        <div className="min-w-0 lg:col-span-7">
          {sentTo ? (
            <Card padding="lg" className="flex flex-col items-start gap-4" role="status">
              <span className="flex size-12 items-center justify-center rounded-round bg-accent text-action-fg">
                <Icon name="check" />
              </span>
              <h2 className="font-display ch-head text-3xl">{t('site.contact.sentTitle')}</h2>
              <p className="text-fg-muted">{t('site.contact.sentBody', { email: sentTo })}</p>
              <Button variant="secondary" onClick={() => setSentTo(null)}>{t('site.contact.another')}</Button>
            </Card>
          ) : (
            <form onSubmit={submit} className="flex flex-col gap-6">
              <div className="flex flex-col gap-2">
                <span className="ch-caps px-1 text-2xs text-fg-muted">{t('site.contact.iAm')}</span>
                <SegmentedControl
                  block
                  label={t('site.contact.iAm')}
                  value={topic}
                  onValueChange={setTopic}
                  options={[
                    { value: 'creator', label: t('site.contact.topicCreator') },
                    { value: 'brand', label: t('site.contact.topicBrand') },
                    { value: 'press', label: t('site.contact.topicPress') },
                    { value: 'other', label: t('site.contact.topicOther') },
                  ]}
                />
              </div>
              <div className="grid gap-6 md:grid-cols-2">
                <TextField label={t('site.contact.name')} icon="user" value={name} onChange={set('name')} required minLength={2} maxLength={120} autoComplete="name" />
                <TextField label={t('site.contact.email')} icon="mail" type="email" value={email} onChange={set('email')} required maxLength={255} autoComplete="email" />
              </div>
              {topic === 'brand' || topic === 'press' ? (
                <TextField label={t('site.contact.company')} hint={t('site.contact.companyHint')} icon="home" value={f.company} onChange={set('company')} maxLength={160} autoComplete="organization" />
              ) : null}
              <TextArea label={t('site.contact.message')} hint={t('site.contact.messageHint')} value={f.message} onChange={set('message')} required minLength={10} maxLength={2000} rows={6} />
              {/* Hidden from people, tempting to bots: a filled-in value means nothing is kept. */}
              <input type="text" name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" value={f.website} onChange={set('website')} className="sr-only" />
              {send.isError ? <Banner>{errorMessage(send.error)}</Banner> : null}
              <div>
                <Button type="submit" size="lg" disabled={send.isPending} className="sm:w-auto">{t('site.contact.send')}</Button>
              </div>
            </form>
          )}
        </div>

        <aside className="flex flex-col gap-4 lg:col-span-5" aria-labelledby="contact-aside">
          <h2 id="contact-aside"><Pill tone="accent">{t('site.contact.asideTitle')}</Pill></h2>
          <Card tone="list" padding="none">
            {asks.map((a) => (
              <button key={a.cta} type="button" onClick={a.go} className="group flex w-full items-center justify-between gap-4 p-5 text-left outline-focus focus-visible:outline-2">
                <span className="flex flex-col gap-1">
                  <span className="text-sm text-fg-muted">{a.q}</span>
                  <span className="font-display text-lg">{a.cta}</span>
                </span>
                <Icon name="arrowUpRight" className="text-accent transition-transform transition-base group-hover:-translate-y-0.5 group-hover:translate-x-0.5" />
              </button>
            ))}
          </Card>
        </aside>
      </section>
    </SiteLayout>
  );
}
