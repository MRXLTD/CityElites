import { t } from '@collabhub/i18n';
import { Banner, Skeleton } from '@collabhub/ui';
import { useQuery } from '@tanstack/react-query';
import { useMemo, type ReactNode } from 'react';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { SiteLayout, type LegalPage, type SiteNav } from './SiteLayout';

const longDate = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });

/** `**bold**` and `[words](address)`, the only marks these texts have. */
function words(text: string): ReactNode[] {
  return text.split(/(\*\*[^*]+\*\*|\[[^\]]+\]\([^)]+\))/).map((part, i) => {
    const link = /^\[([^\]]+)\]\(([^)]+)\)$/.exec(part);
    if (link) return <a key={i} href={link[2]} className="text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">{link[1]}</a>;
    return part.startsWith('**') && part.endsWith('**') ? <strong key={i} className="font-semibold text-fg">{part.slice(2, -2)}</strong> : part;
  });
}

const anchor = (text: string) => text.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

/** /terms and /privacy: our own texts (Admin → Texts), with a list of their parts beside them on a desktop. */
export function LegalScreen({ page, ...nav }: SiteNav & { page: LegalPage }) {
  const api = useApi();
  const text = useQuery({ queryKey: ['page', page], queryFn: async () => unwrap(await api.GET('/pages/{page}', { params: { path: { page } } })), staleTime: 10 * 60_000 });
  const parts = useMemo(() => (text.data?.blocks ?? []).filter((b) => b.kind === 'heading').map((b) => b.text), [text.data]);

  return (
    <SiteLayout current={page} nav={nav} cta={false}>
      <div className="mx-auto max-w-7xl px-5 pb-20 pt-10 md:px-8 lg:pt-16">
        <p className="ch-caps text-2xs text-accent">{text.data ? t('legal.eyebrow', { date: longDate.format(new Date(text.data.version)) }) : ' '}</p>
        <h1 className="mt-3 font-display ch-head text-5xl leading-none tracking-tight text-balance md:text-7xl">{t(`legal.${page}`)}</h1>
        {text.isError ? <Banner className="mt-10">{errorMessage(text.error)}</Banner> : null}
        {text.isPending ? <Skeleton className="mt-10 h-96 rounded-lg" /> : null}
        {text.data ? (
          <div className="mt-10 grid gap-10 lg:mt-16 lg:grid-cols-12">
            <nav aria-label={t(`legal.${page}`)} className="hidden lg:col-span-4 lg:block">
              <ul className="sticky top-28 flex flex-col gap-2.5 text-sm">
                {parts.map((p) => (
                  <li key={p}><a href={`#${anchor(p)}`} className="text-fg-muted outline-focus transition-colors transition-base hover:text-fg focus-visible:outline-2">{p}</a></li>
                ))}
              </ul>
            </nav>
            <article className="flex max-w-3xl flex-col gap-4 leading-relaxed text-fg-muted lg:col-span-8">
              {text.data.blocks.map((b, i) =>
                b.kind === 'heading' ? (
                  <h2 key={i} id={anchor(b.text)} className="mt-8 scroll-mt-28 font-display text-2xl ch-head leading-tight tracking-tight text-fg first:mt-0">{b.text}</h2>
                ) : b.kind === 'list' ? (
                  <ul key={i} className="flex list-disc flex-col gap-2 pl-5">{b.items.map((x, j) => <li key={j}>{words(x)}</li>)}</ul>
                ) : (
                  <p key={i}>{words(b.text)}</p>
                ),
              )}
            </article>
          </div>
        ) : null}
      </div>
    </SiteLayout>
  );
}
