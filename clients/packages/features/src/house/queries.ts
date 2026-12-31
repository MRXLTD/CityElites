import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { components, paths } from '@collabhub/api';
import { useEffect, useState } from 'react';
import { unwrap, useApi } from '../api';
import { saveBlob } from '../download';

export type BuilderBody = components['schemas']['StoreInvitationRequest'];
export type HouseInvitation = components['schemas']['BrandInvitationResource'];
/** Who is booked at once on a date: a status and above, or everyone (null). */
export type InstantStatus = NonNullable<BuilderBody['slots']>[number]['instant_status'];
export type MinStatus = BuilderBody['min_status'];
/** Who an invitation is for, as far as it is written: how many members fit it. */
export type ReachDraft = Pick<BuilderBody, 'content' | 'languages' | 'niche_ids' | 'min_status'>;
export type Options = NonNullable<ReturnType<typeof useHouseOptions>['data']>;
type SlotBody = { starts_at: string; any_time?: boolean; any_from?: string | null; any_until?: string | null; capacity: number; party_size_max?: number; instant_book?: boolean; instant_status?: InstantStatus };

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
    mutationFn: async (body: SlotBody) =>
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
    mutationFn: async ({ id, ...body }: SlotBody & { id: number }) =>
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
    mutationFn: async (body: { collaboration_id: number; card: string; typed?: boolean; /** Booked for another day: it moves to today. */ today?: boolean }) => unwrap(await api.POST('/house/scan', { body })),
    onSuccess: () => {
      refresh();
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
    },
  });
}

/** Edit anything the invitation says (name, texts, rewards, content, who it is for, guests, rules). */
export function useUpdateInvitation(code: string) {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: Partial<BuilderBody>) =>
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

/** An address from the search, or, without a place of their own, a city and how far around it. */
export type PickedPlace = { place_id: string } | { city_id: number; radius_km: Radius };
export type Radius = NonNullable<components['schemas']['PlaceRequest']['radius_km']>;

/** Cities a brand without a place of its own works in. */
export function useAreaCities(q: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['house', 'area-cities', q],
    queryFn: async () => unwrap(await api.GET('/house/locations/cities', { params: { query: { q } } })),
    enabled: q.trim().length >= 2,
    staleTime: 5 * 60_000,
  });
}

/** Another address (or city) in place of one: whoever is booked there is asked. */
export function useChangeLocation() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, picked }: { id: number; picked: PickedPlace }) => unwrap(await api.PATCH('/house/locations/{location}', { params: { path: { location: id } }, body: picked })),
    onSuccess: (data) => {
      qc.setQueryData(['house', 'locations'], data);
      void qc.invalidateQueries({ queryKey: ['house', 'options'] });
      void qc.invalidateQueries({ queryKey: ['house', 'invitations'] });
    },
  });
}

export function useAddLocation() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (picked: PickedPlace) => unwrap(await api.POST('/house/locations', { body: picked })),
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
    mutationFn: async ({ id, instead }: { id: number; /** Where its invitations and bookings go. */ instead?: number }) => unwrap(await api.DELETE('/house/locations/{location}', { params: { path: { location: id }, query: { instead } } })),
    onSuccess: (data) => {
      qc.setQueryData(['house', 'locations'], data);
      void qc.invalidateQueries({ queryKey: ['house', 'options'] });
    },
  });
}

export type ClubFilters = Omit<NonNullable<paths['/house/club']['get']['parameters']['query']>, 'page'>;

export type ClubMember = paths['/house/club']['get']['responses'][200]['content']['application/json']['data'][number];

/** The Club, page by page ("Show more"). */
export function useClub(filters: ClubFilters, enabled = true) {
  const api = useApi();
  return useInfiniteQuery({
    enabled,
    queryKey: ['house', 'club', filters],
    initialPageParam: 1,
    queryFn: async ({ pageParam }) => unwrap(await api.GET('/house/club', { params: { query: { ...filters, page: pageParam } } })),
    getNextPageParam: (last) => (last.meta.page < last.meta.last_page ? last.meta.page + 1 : undefined),
  });
}

/** Everything creators delivered, page by page. */
export function useContent(invitation: string | null, enabled = true) {
  const api = useApi();
  return useInfiniteQuery({
    enabled,
    queryKey: ['house', 'content', invitation],
    initialPageParam: 1,
    queryFn: async ({ pageParam }) => unwrap(await api.GET('/house/content', { params: { query: { page: pageParam, ...(invitation ? { invitation } : {}) } } })),
    getNextPageParam: (last) => (last.meta.page < last.meta.last_page ? last.meta.page + 1 : undefined),
  });
}

/** ... and as one ZIP. */
export function useContentFile() {
  const api = useApi();
  return useMutation({
    mutationFn: async (invitation: string | null) => {
      const res = await api.GET('/house/content/download', { params: { query: invitation ? { invitation } : {} }, parseAs: 'blob' });
      saveBlob(unwrap(res as { data?: Blob; error?: unknown; response: Response }), res.response, 'content.zip');
    },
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

/** How many members fit a draft; what was counted before stays until the new count is there. */
export function useReach(draft: ReachDraft) {
  const api = useApi();
  const key = useSettled(JSON.stringify(draft));
  return useQuery({
    queryKey: ['house', 'reach', key],
    queryFn: async () => unwrap(await api.POST('/house/reach', { body: JSON.parse(key) as never })),
    placeholderData: keepPreviousData,
    staleTime: 60_000,
  });
}

/** Creators who fit a draft, to invite as soon as it is live. */
export function useDraftCreators(draft: ReachDraft & { location_ids?: number[] }, enabled: boolean) {
  const api = useApi();
  const key = JSON.stringify(draft);
  return useQuery({
    queryKey: ['house', 'reach', 'creators', key],
    queryFn: async () => unwrap(await api.POST('/house/reach/creators', { body: JSON.parse(key) as never })).data,
    enabled,
    staleTime: 60_000,
  });
}

/** A value once it has stood still for a moment. */
function useSettled(value: string): string {
  const [settled, setSettled] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setSettled(value), 300);
    return () => clearTimeout(id);
  }, [value]);
  return settled;
}

/** Somebody who is not booked, let in at the door: they agree on their own phone. */
export function useWalkIn() {
  const api = useApi();
  const refresh = useRefresh();
  return useMutation({
    mutationFn: async (body: { invitation: string; card: string; location_id?: number }) => unwrap(await api.POST('/house/scan/walk-in', { body })),
    onSuccess: refresh,
  });
}

/** Opening hours of one location; null = the brand's own again. */
export function useLocationHours() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, hours }: { id: number; hours: { day: number; opens: string | null; closes: string | null }[] | null }) => unwrap(await api.PUT('/house/locations/{location}/hours', { params: { path: { location: id } }, body: { hours } })),
    onSuccess: (data) => {
      qc.setQueryData(['house', 'locations'], data);
      void qc.invalidateQueries({ queryKey: ['house', 'options'] });
      void qc.invalidateQueries({ queryKey: ['profile'] });
    },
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
