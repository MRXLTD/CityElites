import { Banner } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { NichePicker } from './NichePicker';
import { SavedMark } from './SavedField';
import { useUpdateNiches } from './queries';
import { useSaved } from './useSaved';

/** What a creator makes content about: 1 to `max` of the club's niches, saved at every tap. */
export function NichesSection({ niches, initial, max }: { niches: { id: number; name: string }[]; initial: number[]; max: number }) {
  const [chosen, setChosen] = useState<number[]>(initial);
  const save = useUpdateNiches();
  const { saved, error, run } = useSaved();
  useEffect(() => setChosen(initial), [initial]);

  const change = (next: number[]) => {
    setChosen(next);
    // None is not saved: the last one stands until another is chosen.
    if (next.length === 0) return;
    void run(() => save.mutateAsync(next)).then((ok) => {
      if (!ok) setChosen(initial);
    });
  };

  return (
    <div className="flex flex-col gap-2">
      <NichePicker niches={niches} chosen={chosen} max={max} onChange={change} />
      {error ? <Banner>{errorMessage(error)}</Banner> : null}
      <SavedMark on={saved} />
    </div>
  );
}
