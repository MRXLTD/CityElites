import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { components, paths } from '@collabhub/api';
import { unwrap, useApi } from '../api';

export type BuilderBody = components['schemas']['StoreInvitationRequest'];
export type HouseInvitation = components['schemas']['BrandInvitationResource'];
/** Who is booked at once on a date: a status and above, or everyone (null). */
export type InstantStatus = NonNullable<BuilderBody['slots']>[number]['instant_status'];
export type MinStatus = BuilderBody['min_status'];
export type ExtraBody = BuilderBody['extra'];

export function useDesk() {
  const api = useApi();
  return useQuery({ queryKey: ['house', 'desk'], queryFn: async () => unwrap(await api.GET('/house/desk')), refetchInterval: 30_000 });
}

export function useHouseOptions() {
  const api = useApi();
  return useQuery({ queryKey: ['house', 'options'], queryFn: async () => unwrap(await api.GET('/house/options')), staleTime: 5 * 60_000 });
}

export function useHouseInvitations(scope: 'live' | 'ended' | 'all') {
  const api = useApi();
  return useQuery({
    queryKey: ['house', 'invitations', scope],
    queryFn: async () => unwrap(await api.GET('/house/invitations', { params: { query: { scope } } })),
  });
}

export function useHouseInvitation(code: string, enabled = true) {
  const api = useApi();
  return useQuery({
    queryKey: ['house', 'invitation', code],
    queryFn: async () => unwrap(await api.GET('/house/invitations/{offer}', { params: { path: { offer: code } } })),
    enabled,
  });
}

/** Everything that shows invitations or the desk is stale after a change. */
function useRefresh() {
  const qc = useQueryClient();
  return () => {
    void qc.invalidateQueries({ queryKey: ['house'] });
    void qc.invalidateQueries({ queryKey: ['invitations'] });
  };
}

export function usePublish() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: BuilderBody) => unwrap(await api.POST('/house/invitations', { body })),
    onSuccess: refresh,
  });
}

export function useSetStatus(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (status: 'active' | 'inactive') =>
      unwrap(await api.PATCH('/house/invitations/{offer}', { params: { path: { offer: code } }, body: { status } })),
    onSuccess: refresh,
  });
}

export function useAddSlot(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: { starts_at: string; any_time?: boolean; capacity: number; party_size_max?: number; instant_book?: boolean; instant_status?: InstantStatus }) =>
      unwrap(await api.POST('/house/invitations/{offer}/slots', { params: { path: { offer: code } }, body })),
    onSuccess: refresh,
  });
}

export function useRemoveSlot() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (slotId: number) => unwrap(await api.DELETE('/house/slots/{slot}', { params: { path: { slot: slotId } } })),
    onSuccess: refresh,
  });
}

export function useUpdateSlot() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async ({ id, ...body }: { id: number; starts_at: string; any_time?: boolean; capacity: number; party_size_max?: number; instant_book?: boolean; instant_status?: InstantStatus }) =>
      unwrap(await api.PUT('/house/slots/{slot}', { params: { path: { slot: id } }, body })),
    onSuccess: refresh,
  });
}

/** Who a scanned Member card belongs to and their bookings with this brand today. Changes nothing. */
export function useCardLookup() {
  const api = useApi();
  return useMutation({
    mutationFn: async (member: string) => unwrap(await api.GET('/house/scan/{member}', { params: { path: { member } } })),
  });
}

export function useScan() {
  const api = useApi();
  const refresh = useRefresh();
  const qc = useQueryClient();
  return useMutation({
    /** One of today's bookings, with the member code of the scanned card (or of the typed card number). */
    mutationFn: async (body: { collaboration_id: number; card: string; typed?: boolean }) => unwrap(await api.POST('/house/scan', { body })),
    onSuccess: () => {
      refresh();
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
    },
  });
}

/** Edit any invitation field (title, texts, rewards, reach, guests, rules). */
export function useUpdateInvitation(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: Record<string, string | number | boolean | null | number[] | ExtraBody | { type: string; details: string }[]>) =>
      unwrap(await api.PATCH('/house/invitations/{offer}', { params: { path: { offer: code } }, body: body as never })),
    onSuccess: refresh,
  });
}

/** Saves the photos in order (keys of photos it has, or staged tokens); the first is the cover. */
export function useSetImages(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (images: string[]) =>
      unwrap(await api.PUT('/house/invitations/{offer}/images', { params: { path: { offer: code } }, body: { images } })),
    onSuccess: refresh,
  });
}

/** Uploads a new invitation's cover before publishing; returns the token publish needs. */
export function useStageCover() {
  const api = useApi();
  return useMutation({
    mutationFn: async (file: File) => {
      const fd = new FormData();
      fd.append('image', file);
      return unwrap(await api.POST('/house/covers', { body: {} as never, bodySerializer: () => fd, headers: { 'Content-Type': null as never } }));
    },
  });
}

export function useLocations() {
  const api = useApi();
  return useQuery({ queryKey: ['house', 'locations'], queryFn: async () => unwrap(await api.GET('/house/locations')) });
}

/** Address search (LocationIQ, metered): callers debounce and need 3+ characters. */
export function useLocationSearch(q: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['house', 'location-search', q],
    queryFn: async () => unwrap(await api.GET('/house/locations/search', { params: { query: { q } } })),
    enabled: q.trim().length >= 3,
    staleTime: 5 * 60_000,
  });
}

export function useAddLocation() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (placeId: string) => unwrap(await api.POST('/house/locations', { body: { place_id: placeId } })),
    onSuccess: (data) => {
      qc.setQueryData(['house', 'locations'], data);
      void qc.invalidateQueries({ queryKey: ['house', 'options'] });
      void qc.invalidateQueries({ queryKey: ['me'] });
    },
  });
}

export function useRemoveLocation() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (id: number) => unwrap(await api.DELETE('/house/locations/{location}', { params: { path: { location: id } } })),
    onSuccess: (data) => {
      qc.setQueryData(['house', 'locations'], data);
      void qc.invalidateQueries({ queryKey: ['house', 'options'] });
    },
  });
}

export type ClubFilters = Omit<NonNullable<paths['/house/club']['get']['parameters']['query']>, 'page'>;

export type ClubMember = paths['/house/club']['get']['responses'][200]['content']['application/json']['data'][number];

/** The Club, page by page ("Show more"). */
export function useClub(filters: ClubFilters) {
  const api = useApi();
  return useInfiniteQuery({
    queryKey: ['house', 'club', filters],
    initialPageParam: 1,
    queryFn: async ({ pageParam }) => unwrap(await api.GET('/house/club', { params: { query: { ...filters, page: pageParam } } })),
    getNextPageParam: (last) => (last.meta.page < last.meta.last_page ? last.meta.page + 1 : undefined),
  });
}

/** The brand's own list of creators, which only its team sees; or a creator's own list of brands. */
export function useSave(brand: boolean) {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({ username, saved }: { username: string; saved: boolean }) =>
      brand
        ? unwrap(await (saved ? api.PUT : api.DELETE)('/saved/brands/{username}', { params: { path: { username } } }))
        : unwrap(await (saved ? api.PUT : api.DELETE)('/house/saved/{username}', { params: { path: { username } } })),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: brand ? ['saved-brands'] : ['house', 'club'] });
      void qc.invalidateQueries({ queryKey: ['profile'] });
    },
  });
}

/** Places for later today, booked at once; creators nearby are told. */
export function useOfferTonight(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: { starts_at: string; capacity: number; location_id?: number }) =>
      unwrap(await api.POST('/house/invitations/{offer}/tonight', { params: { path: { offer: code } }, body })),
    onSuccess: refresh,
  });
}

/** A closed date takes no new requests; its bookings stay. */
export function useCloseSlot() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async ({ id, closed }: { id: number; closed: boolean }) => unwrap(await api.PUT('/house/slots/{slot}/closed', { params: { path: { slot: id } }, body: { closed } })),
    onSuccess: refresh,
  });
}

/** Creators who fit an invitation. */
export function useSuggestions(code: string, enabled: boolean) {
  const api = useApi();
  return useQuery({
    queryKey: ['house', 'suggestions', code],
    queryFn: async () => unwrap(await api.GET('/house/invitations/{offer}/suggestions', { params: { path: { offer: code } } })).data,
    enabled,
  });
}
