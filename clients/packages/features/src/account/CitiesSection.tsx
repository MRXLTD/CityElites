import { t } from '@collabhub/i18n';
import { Button, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { CityPicker, type City } from './CityPicker';
import { useUpdateCities } from './queries';

/** The cities in Your profile, with their own Save. */
export function CitiesSection({ initial, max }: { initial: City[]; max: number }) {
  const [cities, setCities] = useState<City[]>(initial);
  const save = useUpdateCities();
  const toast = useToast();

  useEffect(() => setCities(initial), [initial]);
  const dirty = cities.map((c) => c.id).join() !== initial.map((c) => c.id).join();

  return (
    <div className="flex flex-col gap-4">
      <CityPicker cities={cities} onChange={setCities} max={max} />
      <Button
        className="self-start"
        disabled={!dirty || cities.length === 0 || save.isPending}
        onClick={() => save.mutate(cities.map((c) => c.id), { onSuccess: () => toast.show(t('account.saved')), onError: (e) => toast.show(errorMessage(e), 'error') })}
      >
        {t('account.save')}
      </Button>
    </div>
  );
}
