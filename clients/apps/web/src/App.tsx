import { t } from '@collabhub/i18n';
import {
  BookingScreen,
  BookingsScreen,
  DiscoverScreen,
  HomeScreen,
  InboxScreen,
  ThreadScreen,
  useUnread,
  InvitationScreen,
  JoinScreen,
  LoginScreen,
  MeScreen,
  PassScreen,
  ReceivedScreen,
  WelcomeScreen,
  useLogout,
  useMe,
} from '@collabhub/features';
import { AppShell, Button, EmptyState, Skeleton, type NavItem } from '@collabhub/ui';
import { lazy, Suspense, type ReactNode } from 'react';
import { Navigate, Outlet, Route, Routes, useLocation, useNavigate, useParams } from 'react-router';

// The brand screens are a separate chunk: creators never download them.
const DeskScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.DeskScreen })));
const InvitationsScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.InvitationsScreen })));
const HouseInvitationScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.HouseInvitationScreen })));
const BuilderScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.BuilderScreen })));
const ScanScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.ScanScreen })));
const Gallery = lazy(() => import('./gallery/Gallery').then((m) => ({ default: m.Gallery })));

const nav: NavItem[] = [
  { href: '/', label: t('nav.home'), icon: 'home' },
  { href: '/discover', label: t('nav.discover'), icon: 'compass' },
  { href: '/bookings', label: t('nav.bookings'), icon: 'ticket' },
  { href: '/inbox', label: t('nav.inbox'), icon: 'chat' },
  { href: '/me', label: t('nav.me'), icon: 'user' },
];

const brandNav: NavItem[] = [
  { href: '/', label: t('house.nav.desk'), icon: 'home' },
  { href: '/invitations', label: t('house.nav.invitations'), icon: 'star' },
  { href: '/requests', label: t('house.nav.requests'), icon: 'users' },
  { href: '/inbox', label: t('house.nav.inbox'), icon: 'chat' },
  { href: '/house', label: t('house.nav.house'), icon: 'user' },
];

const idParam = (v: string | undefined) => Number(v ?? 0);

function Splash() {
  return (
    <div className="bg-backdrop min-h-dvh p-5">
      <Skeleton className="mt-10 h-40 rounded-xl" />
    </div>
  );
}

function BrandNotice() {
  const logout = useLogout();
  return (
    <main className="bg-backdrop flex min-h-dvh items-center justify-center p-5">
      <EmptyState
        icon="star"
        title={t('brandNotice.title')}
        body={t('brandNotice.body')}
        action={<Button variant="secondary" onClick={() => logout.mutate()}>{t('auth.logout')}</Button>}
      />
    </main>
  );
}

function RequireAuth({ children }: { children: ReactNode }) {
  const me = useMe();
  const location = useLocation();
  if (me.isPending) return <Splash />;
  if (!me.data) return <Navigate to="/login" state={{ from: location.pathname }} replace />;
  if (me.data.account_type !== 'influencer' && me.data.account_type !== 'brand') return <BrandNotice />;
  return children;
}

function Shell() {
  const location = useLocation();
  const navigate = useNavigate();
  const me = useMe();
  const isBrand = me.data?.account_type === 'brand';
  const unread = useUnread();
  const items = (isBrand ? brandNav : nav).map((n) => (n.href === '/inbox' ? { ...n, badge: (unread.data ?? 0) > 0 } : n));
  const hideAction = ['/scan', '/invitations/new'].includes(location.pathname);
  const current = items.find((n) => n.href !== '/' && location.pathname.startsWith(n.href))?.href ?? '/';
  return (
    <AppShell
      items={items}
      current={current}
      onNavigate={(href) => navigate(href)}
      brand={t('app.name')}
      navLabel={t('nav.label')}
      action={isBrand && !hideAction ? { label: t('house.scan'), icon: 'scan', onClick: () => navigate('/scan') } : undefined}
    >
      <Suspense fallback={<Splash />}>
        <Outlet />
      </Suspense>
    </AppShell>
  );
}

/** One URL space, two apps: the same paths mean different things for creators and brands. */
function Role({ creator, brand }: { creator: ReactNode; brand: ReactNode }) {
  const me = useMe();
  return me.data?.account_type === 'brand' ? brand : creator;
}

function Login() {
  const navigate = useNavigate();
  const location = useLocation();
  const from = (location.state as { from?: string } | null)?.from ?? '/';
  return <LoginScreen onDone={() => navigate(from, { replace: true })} onJoin={() => navigate('/join')} />;
}

function HouseInvitationRoute() {
  const id = idParam(useParams().id);
  const navigate = useNavigate();
  return <HouseInvitationScreen id={id} onBack={() => navigate('/invitations')} onRequests={() => navigate('/requests')} />;
}

function RequestRoute() {
  const id = idParam(useParams().id);
  const navigate = useNavigate();
  return <BookingScreen id={id} onBack={() => navigate('/requests')} onPass={() => undefined} />;
}

function InboxRoute() {
  const navigate = useNavigate();
  return <InboxScreen onOpen={(id) => navigate(`/inbox/${id}`)} />;
}

function ThreadRoute() {
  const id = idParam(useParams().id);
  const navigate = useNavigate();
  const me = useMe();
  const booking = me.data?.account_type === 'brand' ? `/requests/${id}` : `/bookings/${id}`;
  return <ThreadScreen id={id} onBack={() => navigate('/inbox')} onOpenBooking={() => navigate(booking)} />;
}

function WelcomeRoute() {
  const token = useParams().token ?? '';
  const navigate = useNavigate();
  return <WelcomeScreen token={token} onDone={() => navigate('/', { replace: true })} />;
}

function InvitationRoute() {
  const id = idParam(useParams().id);
  const navigate = useNavigate();
  return <InvitationScreen id={id} onBack={() => navigate('/discover')} onBooked={(cid) => navigate(`/bookings/${cid}`)} />;
}

function BookingRoute() {
  const id = idParam(useParams().id);
  const navigate = useNavigate();
  return <BookingScreen id={id} onBack={() => navigate('/bookings')} onPass={() => navigate(`/bookings/${id}/pass`)} />;
}

function PassRoute() {
  const id = idParam(useParams().id);
  const navigate = useNavigate();
  return <PassScreen id={id} onBack={() => navigate(`/bookings/${id}`)} />;
}

export function App() {
  const navigate = useNavigate();
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/join" element={<JoinScreen onSent={() => navigate('/join/received')} onLogin={() => navigate('/login')} />} />
      <Route path="/join/received" element={<ReceivedScreen onBack={() => navigate('/login')} />} />
      <Route path="/welcome/:token" element={<WelcomeRoute />} />
      <Route
        path="/gallery"
        element={
          <Suspense fallback={<Splash />}>
            <Gallery />
          </Suspense>
        }
      />
      <Route
        element={
          <RequireAuth>
            <Shell />
          </RequireAuth>
        }
      >
        <Route index element={<Role brand={<DeskScreen onOpenRequest={(id) => navigate(`/requests/${id}`)} onSeeRequests={() => navigate('/requests')} onScan={() => navigate('/scan')} />} creator={<HomeScreen onOpenBooking={(id) => navigate(`/bookings/${id}`)} onBrowse={() => navigate('/discover')} onPass={(id) => navigate(`/bookings/${id}/pass`)} />} />} />
        <Route path="discover" element={<DiscoverScreen onOpen={(id) => navigate(`/discover/${id}`)} />} />
        <Route path="discover/:id" element={<InvitationRoute />} />
        <Route path="bookings" element={<BookingsScreen onOpen={(id) => navigate(`/bookings/${id}`)} />} />
        <Route path="bookings/:id" element={<BookingRoute />} />
        <Route path="bookings/:id/pass" element={<PassRoute />} />
        <Route path="inbox" element={<InboxRoute />} />
        <Route path="inbox/:id" element={<ThreadRoute />} />
        <Route path="invitations" element={<InvitationsScreen onOpen={(id) => navigate(`/invitations/${id}`)} onNew={() => navigate('/invitations/new')} />} />
        <Route path="invitations/new" element={<BuilderScreen onBack={() => navigate('/invitations')} onPublished={(id) => navigate(`/invitations/${id}`, { replace: true })} />} />
        <Route path="invitations/:id" element={<HouseInvitationRoute />} />
        <Route path="requests" element={<BookingsScreen side="brand" onOpen={(id) => navigate(`/requests/${id}`)} />} />
        <Route path="requests/:id" element={<RequestRoute />} />
        <Route path="scan" element={<ScanScreen onBack={() => navigate('/')} />} />
        <Route path="house" element={<MeScreen onLoggedOut={() => navigate('/login', { replace: true })} />} />
        <Route path="me" element={<MeScreen onLoggedOut={() => navigate('/login', { replace: true })} />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
