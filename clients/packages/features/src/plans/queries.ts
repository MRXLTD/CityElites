import type { paths } from '@collabhub/api';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export type PriceList = paths['/plans']['get']['responses']['200']['content']['application/json'];
export type Plan = PriceList['plans'][number];
export type HousePlan = paths['/house/plan']['get']['responses']['200']['content']['application/json'];
export type OurPlan = HousePlan['plans'][number];

const KEY = ['house', 'plan'];

/** What brands pay for. `from`: the code in the link of a brand that brings in another. */
export function usePriceList(from?: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['plans', from ?? ''],
    queryFn: async () => unwrap(await api.GET('/plans', { params: { query: from ? { from } : {} } })),
    staleTime: 5 * 60_000,
  });
}

export function useHousePlan(enabled = true) {
  const api = useApi();
  return useQuery({ queryKey: KEY, queryFn: async () => unwrap(await api.GET('/house/plan')), enabled });
}

/** What a plan leaves out shows in many places: everything of the brand's is asked again. */
function useAgain() {
  const qc = useQueryClient();
  return () => void qc.invalidateQueries({ queryKey: ['house'] });
}

/** Back from the payment provider: what happened there. */
export function useRefreshPlan() {
  const api = useApi();
  const qc = useQueryClient();
  const again = useAgain();
  return useMutation({
    mutationFn: async (session?: string) => unwrap(await api.POST('/house/plan/refresh', { body: session ? { session } : {} })),
    onSuccess: (plan) => {
      qc.setQueryData(KEY, plan);
      again();
    },
  });
}

/** The page where they pay. */
export function useCheckout() {
  const api = useApi();
  return useMutation({ mutationFn: async ({ plan, currency, period }: { plan: string; currency: string; period: 'month' | 'year' }) => unwrap(await api.POST('/house/plan/checkout', { body: { plan, currency: currency === 'gbp' ? 'gbp' : 'eur', period } })).url });
}

/** Another plan: the address of the page that confirms it, or null when it is done. */
export function useChangePlan() {
  const api = useApi();
  const again = useAgain();
  return useMutation({ mutationFn: async (body: { plan: string; period: 'month' | 'year' }) => unwrap(await api.POST('/house/plan/change', { body })).url, onSuccess: again });
}

export function useEndPlan() {
  const api = useApi();
  const again = useAgain();
  return useMutation({ mutationFn: async () => unwrap(await api.POST('/house/plan/cancel')), onSuccess: again });
}

export function useKeepPlan() {
  const api = useApi();
  const again = useAgain();
  return useMutation({ mutationFn: async () => unwrap(await api.POST('/house/plan/resume')), onSuccess: again });
}

/** The provider's page for the card and the billing details. */
export function useBillingPage() {
  const api = useApi();
  return useMutation({ mutationFn: async (card: boolean) => unwrap(await api.POST('/house/plan/details', { body: { card } })).url });
}
