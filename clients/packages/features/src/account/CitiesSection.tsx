import { Banner } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { CityPicker, type City } from './CityPicker';
import { SavedMark } from './SavedField';
import { useUpdateCities } from './queries';
import { useSaved } from './useSaved';

/** The cities in Your profile: every change is saved at once. The last one stays until there is another. */
export function CitiesSection({ initial, max }: { initial: City[]; max: number }) {
  const [cities, setCities] = useState<City[]>(initial);
  const save = useUpdateCities();
  const { saved, error, run } = useSaved();

  useEffect(() => setCities(initial), [initial]);

  const change = (next: City[]) => {
    setCities(next);
    if (next.length === 0) return;
    void run(() => save.mutateAsync(next.map((c) => c.id))).then((ok) => {
      if (!ok) setCities(initial);
    });
  };

  return (
    <div className="flex flex-col gap-2">
      <CityPicker cities={cities} onChange={change} max={max} />
      {error ? <Banner>{errorMessage(error)}</Banner> : null}
      <SavedMark on={saved} />
    </div>
  );
}
