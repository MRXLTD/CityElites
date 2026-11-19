import { useQuery } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export function useCard() {
  const api = useApi();
  return useQuery({ queryKey: ['card'], queryFn: async () => unwrap(await api.GET('/me/card')) });
}
