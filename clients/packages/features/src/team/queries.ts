import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import { forget, signedIn } from '../brand';
import { useSignedIn } from '../session';

/** Change over to another of their brands. A paused one comes back. */
export function useChooseBrand() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({ mutationFn: async (brand: string) => unwrap(await api.POST('/me/brand', { body: { brand } })), onSuccess: enter });
}

/** One more brand for this login; it sets itself up next. */
export function useOpenBrand() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({ mutationFn: async (name: string) => unwrap(await api.POST('/me/brands', { body: { business_name: name } })), onSuccess: enter });
}

/** Leave the team of the brand shown. With no other brand the login is gone, and nobody is signed in. */
export function useLeaveTeam() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => unwrap(await api.POST('/me/leave-team')),
    onSuccess: async (r) => {
      if (r.signed_in) return qc.invalidateQueries({ queryKey: ['me'] });
      qc.setQueryData(['me'], signedIn(qc, null));
      forget(qc);
    },
  });
}

export function useTeam() {
  const api = useApi();
  return useQuery({ queryKey: ['house', 'team'], queryFn: async () => unwrap(await api.GET('/house/team')) });
}

export type Team = NonNullable<ReturnType<typeof useTeam>['data']>;
export type TeamMember = Team['members'][number];
/** What somebody may do; the owner is one of the managers and more. */
export type Access = 'staff' | 'manager';
export type TeamInvite = Team['invites'][number];

/** Every change answers with the whole team. */
function useTeamWrite<V>(fn: (v: V) => Promise<Team>) {
  const qc = useQueryClient();
  return useMutation({ mutationFn: fn, onSuccess: (team) => qc.setQueryData(['house', 'team'], team) });
}

/** `places` null: every location. */
export function useInvite() {
  const api = useApi();
  return useTeamWrite(async ({ email, access, places }: { email: string; access: Access; places: number[] | null }) => unwrap(await api.POST('/house/team/invites', { body: { email, access, location_ids: places } })));
}

export function useResendInvite() {
  const api = useApi();
  return useTeamWrite(async (invite: number) => unwrap(await api.POST('/house/team/invites/{invite}/resend', { params: { path: { invite } } })));
}

export function useWithdrawInvite() {
  const api = useApi();
  return useTeamWrite(async (invite: number) => unwrap(await api.DELETE('/house/team/invites/{invite}', { params: { path: { invite } } })));
}

export function useAssign() {
  const api = useApi();
  return useTeamWrite(async ({ seat, access, places }: { seat: number; access?: Access; places: number[] | null }) => unwrap(await api.PATCH('/house/team/{seat}', { params: { path: { seat } }, body: { access, location_ids: places } })));
}

/** Hand the brand on, confirmed with the password or an emailed code (`handover`). */
export function useHandOver() {
  const api = useApi();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({ seat, ...body }: { seat: number; password?: string; code?: string }) => unwrap(await api.POST('/house/team/{seat}/owner', { params: { path: { seat } }, body })),
    onSuccess: async (r) => {
      if (r.signed_in) return qc.invalidateQueries();
      qc.setQueryData(['me'], signedIn(qc, null));
      forget(qc);
    },
  });
}

export function useRemoveFromTeam() {
  const api = useApi();
  return useTeamWrite(async (seat: number) => unwrap(await api.DELETE('/house/team/{seat}', { params: { path: { seat } } })));
}

/** What the emailed link says, for whoever opens it. */
export function useTeamInvite(token: string) {
  const api = useApi();
  return useQuery({
    queryKey: ['join', 'team', token],
    queryFn: async () => unwrap(await api.GET('/team/invitation/{token}', { params: { path: { token } } })),
    retry: false,
  });
}

export function useJoinTeam() {
  const api = useApi();
  const enter = useSignedIn();
  return useMutation({
    mutationFn: async (body: { token: string; name?: string }) => unwrap(await api.POST('/team/accept', { body })),
    onSuccess: (data) => enter(data.user),
  });
}
