import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, SegmentedControl, TextArea, TextField } from '@collabhub/ui';
import { useMutation } from '@tanstack/react-query';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { PhotoHero, PhotoStrip, Reveal, RoundArrow, RoundSubmit, SideLabel, photo } from './blocks';
import { SiteLayout, type SiteNav } from './SiteLayout';

const COLUMNS = [
  { topic: 'creator', title: 'colCreators', body: 'colCreatorsBody', photo: 'face-1' },
  { topic: 'brand', title: 'colBrands', body: 'colBrandsBody', photo: 'venue-chef' },
  { topic: 'press', title: 'colPress', body: 'colPressBody', photo: 'venue-stage' },
] as const;
const STRIP = ['venue-cafe', 'face-3', 'venue-garnish', 'step-table', 'venue-room', 'face-2', 'venue-plates', 'step-pour', 'venue-pool', 'face-5'];

type Topic = 'creator' | 'brand' | 'press' | 'other';
type Form = { name: string; email: string; company: string; message: string; website: string };

function useSendContact() {
  const api = useApi();
  return useMutation({
    mutationFn: async (body: Form & { topic: Topic }) => unwrap(await api.POST('/contact', { body })),
  });
}

/**
 * /contact, laid out like the Rawtracks contact page: a full-bleed photo, three
 * topic columns whose round arrows pick the topic and bring the form into view,
 * then the form with the big round Send disc. Read by a person (Admin → Messages).
 */
export function ContactScreen(nav: SiteNav) {
  const me = useMe();
  const send = useSendContact();
  const [topic, setTopic] = useState<Topic>('creator');
  const [f, setF] = useState<Form>({ name: '', email: '', company: '', message: '', website: '' });
  const [sentTo, setSentTo] = useState<string | null>(null);
  const formRef = useRef<HTMLDivElement>(null);
  const pick = (x: Topic) => {
    setTopic(x);
    setSentTo(null);
    formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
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
      <PhotoHero src={photo('hero-restaurant')} eyebrow={t('site.contact.eyebrow')} title={t('site.contact.title')} lead={t('site.contact.lead')} />

      <section className="mx-auto grid max-w-7xl gap-12 px-5 py-24 md:grid-cols-3 md:gap-8 md:px-8">
        {COLUMNS.map((c, i) => (
          <Reveal key={c.topic} delay={i as 0 | 1 | 2} className="group flex flex-col gap-6">
            <div className="aspect-video overflow-hidden">
              <img src={photo(c.photo)} alt="" aria-hidden="true" loading="lazy" className="size-full object-cover grayscale transition-transform transition-slow group-hover:scale-105" />
            </div>
            <h2 className="font-display ch-head text-3xl md:text-4xl">{t(`site.contact.${c.title}`)}</h2>
            <p className="text-fg-muted">{t(`site.contact.${c.body}`)}</p>
            <RoundArrow label={`${t('site.contact.writeTo')}: ${t(`site.contact.${c.title}`)}`} onClick={() => pick(c.topic)} />
          </Reveal>
        ))}
      </section>

      <section ref={formRef} className="relative mx-auto grid max-w-7xl scroll-mt-24 gap-10 px-5 pb-24 md:px-8 lg:grid-cols-12" aria-labelledby="contact-form">
        <SideLabel>{t('site.contact.formSide')}</SideLabel>
        <div className="lg:col-span-7">
          <h2 id="contact-form" className="mb-10 font-display ch-head text-4xl md:text-6xl">{t('site.contact.formTitle')}</h2>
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
              <div className="flex justify-end">
                <RoundSubmit label={t('site.contact.send')} disabled={send.isPending} />
              </div>
            </form>
          )}
        </div>

        <aside className="flex flex-col gap-4 lg:col-span-5" aria-labelledby="contact-aside">
          <h2 id="contact-aside" className="ch-caps text-xs text-fg-subtle">{t('site.contact.asideTitle')}</h2>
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

      <PhotoStrip photos={STRIP.map(photo)} label={t('site.strip')} />
    </SiteLayout>
  );
}
