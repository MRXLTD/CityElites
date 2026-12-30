import { t } from '@collabhub/i18n';
import { Button, Card, EmptyState, Icon, cx } from '@collabhub/ui';
import type { ReactNode } from 'react';
import { folds } from '../folds';
import { aboutIcon } from './about';
import type { useProfile } from './queries';

type Profile = NonNullable<ReturnType<typeof useProfile>['data']>;

function Fact({ icon, label, className, children }: { icon: string; label: string; className?: string; children: ReactNode }) {
  return (
    <Card className={cx('flex min-w-0 flex-col gap-3', className)}>
      <Icon name={aboutIcon(icon)} className="text-accent" />
      <div className="flex min-w-0 flex-col gap-1">
        <h3 className="ch-caps text-2xs text-fg-muted">{label}</h3>
        {children}
      </div>
    </Card>
  );
}

/**
 * The About tab in blocks (user decision 2026-12-26): their answers, the first
 * on the accent's artwork, what is good to know, and their own words. Only what they
 * filled in; one's own empty page says how to begin.
 */
export function AboutTab({ p, onWrite }: { p: Profile; onWrite?: () => void }) {
  const a = p.about;
  const brand = p.type === 'brand';
  if (!a) {
    return (
      <div className="flex flex-col items-center gap-6 py-10">
        <EmptyState icon="pencil" title={t('profile.aboutEmptyTitle')} body={t(brand ? 'profile.aboutEmptyUs' : 'profile.aboutEmptyMe')} />
        {onWrite ? <Button onClick={onWrite}>{t('profile.aboutWrite')}</Button> : null}
      </div>
    );
  }
  const facts = a.details.length + a.hours.length + a.links.length > 0;
  return (
    <div className="flex flex-col gap-3 md:gap-4">
      {a.answers.length ? (
        <ul className={cx('grid gap-3 md:gap-4', a.answers.length > 1 && 'md:grid-cols-2', a.answers.length > 2 && 'lg:grid-cols-3')}>
          {a.answers.map((x, i) => (
            <li key={x.key} style={i === 0 ? folds.style : undefined} className={cx('flex min-w-0 flex-col gap-3 rounded-lg p-5', i === 0 ? folds.className : 'bg-surface ring-1 ring-border', a.answers.length === 3 && i === 0 && 'md:max-lg:col-span-2')}>
              <h3 className={cx('ch-caps text-2xs', i > 0 && 'text-fg-muted')}>{x.question}</h3>
              <p className={cx('font-display leading-snug break-words', i === 0 ? 'text-2xl' : 'text-xl')}>{x.answer}</p>
            </li>
          ))}
        </ul>
      ) : null}
      {facts ? <h2 className={cx('font-display text-2xl ch-head tracking-tight', a.answers.length > 0 && 'mt-4')}>{t('profile.goodToKnow')}</h2> : null}
      {facts ? (
        <div className="ch-answers">
          {a.hours.length ? (
            <Fact icon="hours" label={t('profile.hours')} className="ch-answer-wide">
              <ul className="flex flex-col gap-1.5 pt-1">
                {a.hours.map((h) => (
                  <li key={h.days} className="flex justify-between gap-4"><span>{h.days}</span><span className="text-right text-fg-muted">{h.time}</span></li>
                ))}
              </ul>
            </Fact>
          ) : null}
          {a.details.map((d) => (
            <Fact key={d.key} icon={d.key} label={d.label}><p className="break-words">{d.value}</p></Fact>
          ))}
          {a.links.length ? (
            <Fact icon="links" label={t('profile.links')} className="ch-answer-wide">
              <ul className="-mb-2 flex flex-col divide-y divide-border">
                {a.links.map((l) => (
                  <li key={l.url}>
                    {/* Typed by a member: it opens beside the app, and says nothing good about the page to search engines. */}
                    <a href={l.url} target="_blank" rel="noopener noreferrer nofollow ugc" className="flex min-h-11 items-center justify-between gap-3 outline-focus hover:text-accent focus-visible:outline-2">
                      <span className="min-w-0 truncate">{l.name}</span>
                      <Icon name="arrowUpRight" size="sm" className="text-fg-muted" />
                    </a>
                  </li>
                ))}
              </ul>
            </Fact>
          ) : null}
        </div>
      ) : null}
      {a.more ? (
        <Card className="flex flex-col gap-2">
          <h3 className="ch-caps text-2xs text-fg-muted">{t(brand ? 'profile.moreUs' : 'profile.moreMe')}</h3>
          <p className="break-words whitespace-pre-line">{a.more}</p>
        </Card>
      ) : null}
    </div>
  );
}
