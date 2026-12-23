import { t } from '@collabhub/i18n';
import { Button, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { NichePicker } from './NichePicker';
import { useUpdateNiches } from './queries';

/** What a creator makes content about: 1 to `max` of the club's niches. */
export function NichesSection({ niches, initial, max }: { niches: { id: number; name: string }[]; initial: number[]; max: number }) {
  const [chosen, setChosen] = useState<number[]>(initial);
  const save = useUpdateNiches();
  const toast = useToast();
  useEffect(() => setChosen(initial), [initial]);
  const key = (ids: number[]) => ids.join();

  return (
    <div className="flex flex-col gap-4">
      <NichePicker niches={niches} chosen={chosen} max={max} onChange={setChosen} />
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
