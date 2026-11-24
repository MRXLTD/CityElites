import { t } from '@collabhub/i18n';
import { Button, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { useUpdateNiches } from './queries';

/** What a creator makes content about: 1 to `max` of the club's niches. */
export function NichesSection({ niches, initial, max }: { niches: { id: number; name: string }[]; initial: number[]; max: number }) {
  const [chosen, setChosen] = useState<number[]>(initial);
  const save = useUpdateNiches();
  const toast = useToast();
  useEffect(() => setChosen(initial), [initial]);
  const key = (ids: number[]) => [...ids].sort((a, b) => a - b).join();
  const full = chosen.length >= max;

  return (
    <div className="flex flex-col gap-4">
      <div role="group" aria-label={t('account.niches')} className="flex flex-wrap gap-2">
        {niches.map((n) => {
          const on = chosen.includes(n.id);
          return (
            <button
              key={n.id}
              type="button"
              aria-pressed={on}
              disabled={!on && full}
              onClick={() => setChosen((l) => (on ? l.filter((x) => x !== n.id) : [...l, n.id]))}
              className="ch-caps grow rounded-control bg-transparent px-4 py-2.5 text-center text-xs text-fg ring-1 ring-border-strong outline-focus focus-visible:outline-2 disabled:text-fg-muted aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
            >
              {n.name}
            </button>
          );
        })}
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
