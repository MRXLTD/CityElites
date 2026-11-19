import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { paths } from '@collabhub/api';
import { unwrap, useApi } from '../api';

export type Preferences = NonNullable<paths['/me/preferences']['patch']['requestBody']>['content']['application/json'];

/** Saves appearance/accent/chime to the account, so every device follows. */
export function useSavePreferences() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: Omit<Preferences, 'accent_color' | 'card_finish'> & { accent_color?: string; card_finish?: string }) => unwrap(await api.PATCH('/me/preferences', { body: body as Preferences })),
    onSuccess: (user) => qc.setQueryData(['me'], user),
  });
}
