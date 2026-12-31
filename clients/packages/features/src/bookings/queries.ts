import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';

export type Scope = 'now' | 'requests' | 'sent' | 'upcoming' | 'delivery' | 'past' | 'today';

/** How a past booking stands. */
export type Ended = 'delivered' | 'completed' | 'cancelled' | 'declined' | 'no_show' | 'expired';

export function useCollaborations(scope: Scope | undefined, status?: Ended) {
  const api = useApi();
  return useQuery({
    queryKey: ['collaborations', scope ?? 'all', ...(status ? [status] : [])],
    queryFn: async () => unwrap(await api.GET('/collaborations', { params: { query: { scope, status, per_page: 50 } } })),
  });
}

/** A list on its own page: fifty at a time, more on request. */
export function useBookingList(scope: Scope, status?: Ended, enabled = true) {
  const api = useApi();
  const qc = useQueryClient();
  type First = Awaited<ReturnType<typeof first>>;
  const first = async (page: number) => unwrap(await api.GET('/collaborations', { params: { query: { scope, status, per_page: 50, page } } }));
  return useInfiniteQuery({
    enabled,
    queryKey: ['collaborations', scope, 'pages', status ?? ''],
    queryFn: ({ pageParam }) => first(pageParam),
    initialPageParam: 1,
    // Home has asked for the first page already: it stands at once, and without internet too.
    placeholderData: () => {
      const known = status ? undefined : qc.getQueryData<First>(['collaborations', scope]);
      return known && { pages: [known], pageParams: [1] };
    },
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
    select: (data) => data.pages.flatMap((p) => p.data),
  });
}

/** How many items each list tab holds (past is not counted), for the tab bubbles. Refreshed with every booking change. */
export function useCollaborationCounts() {
  const api = useApi();
  return useQuery({
    queryKey: ['collaborations', 'counts'],
    queryFn: async () => unwrap(await api.GET('/collaborations/counts')),
    refetchInterval: 60_000,
  });
}

export function useCollaboration(code: string, /** Asked again every so many milliseconds. */ every?: number) {
  const api = useApi();
  return useQuery({
    queryKey: ['collaboration', code],
    queryFn: async () => unwrap(await api.GET('/collaborations/{collaboration}', { params: { path: { collaboration: code } } })),
    enabled: code !== '',
    refetchInterval: every,
  });
}

/** Runs one of the simple actions (accept, decline, cancel, complete) and refreshes everything that shows bookings. */
export function useAction(code: string, action: 'accept' | 'decline' | 'cancel' | 'complete') {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => {
      const path = `/collaborations/{collaboration}/${action}` as const;
      return unwrap(await api.POST(path, { params: { path: { collaboration: code } }, body: {} as never }));
    },
    onSuccess: (c) => {
      qc.setQueryData(['collaboration', code], c);
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
      void qc.invalidateQueries({ queryKey: ['inbox', 'summary'] });
      void qc.invalidateQueries({ queryKey: ['invitations'] });
      // The brand Desk lists the same requests.
      void qc.invalidateQueries({ queryKey: ['house'] });
      void qc.invalidateQueries({ queryKey: ['notifications'] });
      void qc.invalidateQueries({ queryKey: ['thread', code] });
    },
  });
}

export function useDeliver(code: string) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { links?: string[]; note?: string; ad_labelled: true }) =>
      unwrap(await api.POST('/collaborations/{collaboration}/delivery', { params: { path: { collaboration: code } }, body })),
    onSuccess: (c) => {
      qc.setQueryData(['collaboration', code], c);
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
      void qc.invalidateQueries({ queryKey: ['inbox', 'summary'] });
      void qc.invalidateQueries({ queryKey: ['thread', code] });
    },
  });
}

/** Where to send a gift. The answer is the booking. */
export function useGiftAddress(code: string) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body: { name: string; line1: string; line2?: string; postal_code: string; city: string; country: string }) =>
      unwrap(await api.PUT('/collaborations/{collaboration}/gift/address', { params: { path: { collaboration: code } }, body })),
    onSuccess: (c) => {
      qc.setQueryData(['collaboration', code], c);
      void qc.invalidateQueries({ queryKey: ['inbox', 'summary'] });
      void qc.invalidateQueries({ queryKey: ['notifications'] });
    },
  });
}

/** A picture for the delivery, kept until it is handed in. The answer is the booking. */
export function useAddPicture(code: string) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (file: File) => {
      const form = new FormData();
      form.append('picture', file);
      return unwrap(await api.POST('/collaborations/{collaboration}/pictures', { params: { path: { collaboration: code } }, body: {} as never, bodySerializer: () => form, headers: { 'Content-Type': null as never } }));
    },
    onSuccess: (c) => qc.setQueryData(['collaboration', code], c),
  });
}

export function useRemovePicture(code: string) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (picture: number) => unwrap(await api.DELETE('/collaborations/{collaboration}/pictures/{picture}', { params: { path: { collaboration: code, picture } } })),
    onSuccess: (c) => qc.setQueryData(['collaboration', code], c),
  });
}

/** Posts to a collaboration sub-path (rating, reschedule…) and refreshes every list that shows bookings. */
export function useCollabPost<B extends object = Record<string, never>>(code: string, path: 'rating' | 'reschedule' | 'reschedule/accept' | 'reschedule/decline' | 'changes' | 'conversation' | 'arrival' | 'objection' | 'delivery/extend' | 'delivery/close' | 'terms' | 'gift/sent' | 'gift/received' | 'start') {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (body?: B) =>
      unwrap(
        // The generated client types each path separately; these share one response shape.
        await (api.POST as unknown as (p: string, o: object) => Promise<{ data?: unknown; error?: unknown; response: Response }>)(`/collaborations/{collaboration}/${path}`, {
          params: { path: { collaboration: code } },
          body: body ?? {},
        }),
      ) as NonNullable<ReturnType<typeof useCollaboration>['data']>,
    onSuccess: (c) => {
      qc.setQueryData(['collaboration', code], c);
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
      void qc.invalidateQueries({ queryKey: ['inbox', 'summary'] });
      void qc.invalidateQueries({ queryKey: ['house'] });
      void qc.invalidateQueries({ queryKey: ['thread', code] });
    },
  });
}
