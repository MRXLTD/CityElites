import { t } from '@collabhub/i18n';
import { Button, Icon, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { useUpdateNiches } from './queries';

/** What a creator makes content about: 1 to `max` of the club's niches. */
export function NichesSection({ niches, initial, max }: { niches: { id: number; name: string }[]; initial: number[]; max: number }) {
  const [chosen, setChosen] = useState<number[]>(initial);
  const save = useUpdateNiches();
  const toast = useToast();
  useEffect(() => setChosen(initial), [initial]);
  const key = (ids: number[]) => ids.join();
  const full = chosen.length >= max;

  return (
    <div className="flex flex-col gap-4">
      {/* A field holding the chosen niches as removable pills; the rest below it,
          dimmed once the limit is reached (user decision 2026-12-19). */}
      <div role="group" aria-label={t('account.niches')} className="flex min-h-14 flex-wrap items-center gap-2 rounded-lg bg-surface px-3 py-2.5 ring-1 ring-border-strong">
        {chosen.length === 0 ? <span className="px-1 text-sm text-fg-muted">{t('account.nichesEmpty')}</span> : null}
        {chosen.map((id) => {
          const n = niches.find((x) => x.id === id);
          if (!n) return null;
          return (
            <span key={id} className="ch-caps inline-flex items-center gap-1 rounded-pill bg-action-gradient py-1.5 pl-3 pr-1.5 text-xs text-action-fg">
              {n.name}
              <button
                type="button"
                aria-label={t('account.nicheRemove', { name: n.name })}
                onClick={() => setChosen((l) => l.filter((x) => x !== id))}
                className="flex size-5 items-center justify-center rounded-round outline-focus hover:bg-bg/20 focus-visible:outline-2"
              >
                <Icon name="close" size="sm" />
              </button>
            </span>
          );
        })}
      </div>
      <div role="group" aria-label={t('account.nichesAdd')} className="flex flex-wrap gap-2">
        {niches.filter((n) => !chosen.includes(n.id)).map((n) => (
          <button
            key={n.id}
            type="button"
            disabled={full}
            onClick={() => setChosen((l) => [...l, n.id])}
            className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-center text-xs text-fg ring-1 ring-border-strong outline-focus transition-opacity transition-base focus-visible:outline-2 disabled:opacity-40"
          >
            {n.name}
          </button>
        ))}
      </div>
      <Button
        className="self-start"
        disabled={chosen.length === 0 || key(chosen) === key(initial) || save.isPending}
        onClick={() => save.mutate(chosen, { onSuccess: () => toast.show(t('account.saved')), onError: (e) => toast.show(errorMessage(e), 'error') })}
      >
        {t('account.save')}
      </Button>
    </div>
  );
}
