import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { paths } from '@collabhub/api';
import { unwrap, useApi } from '../api';

export type AboutInput = NonNullable<paths['/account/about']['put']['requestBody']>['content']['application/json'];

/** The intro line and the About tab, with everything there is to choose from. */
export function useAbout() {
  const api = useApi();
  return useQuery({ queryKey: ['account', 'about'], queryFn: async () => unwrap(await api.GET('/account/about')) });
}

export type About = NonNullable<ReturnType<typeof useAbout>['data']>;

/** Only the parts sent are replaced. */
export function useSaveAbout() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: AboutInput) => unwrap(await api.PUT('/account/about', { body })),
    onSuccess: (about) => {
      qc.setQueryData(['account', 'about'], about);
      void qc.invalidateQueries({ queryKey: ['profile'] });
    },
  });
}
