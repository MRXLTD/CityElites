import { t } from '@collabhub/i18n';
import {
  BookingScreen,
  BookingsScreen,
  DiscoverScreen,
  HomeScreen,
  InvitationScreen,
  LoginScreen,
  MeScreen,
  PassScreen,
  useLogout,
  useMe,
} from '@collabhub/features';
import { AppShell, Button, EmptyState, Skeleton, type NavItem } from '@collabhub/ui';
import { lazy, Suspense, type ReactNode } from 'react';
import { Navigate, Outlet, Route, Routes, useLocation, useNavigate, useParams } from 'react-router';

const Gallery = lazy(() => import('./gallery/Gallery').then((m) => ({ default: m.Gallery })));

const nav: NavItem[] = [
  { href: '/', label: t('nav.home'), icon: 'home' },
  { href: '/discover', label: t('nav.discover'), icon: 'compass' },
  { href: '/bookings', label: t('nav.bookings'), icon: 'ticket' },
  { href: '/inbox', label: t('nav.inbox'), icon: 'chat' },
  { href: '/me', label: t('nav.me'), icon: 'user' },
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

function RequireCreator({ children }: { children: ReactNode }) {
  const me = useMe();
  const location = useLocation();
  if (me.isPending) return <Splash />;
  if (!me.data) return <Navigate to="/login" state={{ from: location.pathname }} replace />;
  if (me.data.account_type !== 'influencer') return <BrandNotice />;
  return children;
}

function Shell() {
  const location = useLocation();
  const navigate = useNavigate();
  const current = nav.find((n) => n.href !== '/' && location.pathname.startsWith(n.href))?.href ?? '/';
  return (
    <AppShell items={nav} current={current} onNavigate={(href) => navigate(href)} brand={t('app.name')} navLabel={t('nav.label')}>
      <Outlet />
    </AppShell>
  );
}

function Login() {
  const navigate = useNavigate();
  const location = useLocation();
  const from = (location.state as { from?: string } | null)?.from ?? '/';
  return <LoginScreen onDone={() => navigate(from, { replace: true })} />;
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
          <RequireCreator>
            <Shell />
          </RequireCreator>
        }
      >
        <Route index element={<HomeScreen onOpenBooking={(id) => navigate(`/bookings/${id}`)} onBrowse={() => navigate('/discover')} onPass={(id) => navigate(`/bookings/${id}/pass`)} />} />
        <Route path="discover" element={<DiscoverScreen onOpen={(id) => navigate(`/discover/${id}`)} />} />
        <Route path="discover/:id" element={<InvitationRoute />} />
        <Route path="bookings" element={<BookingsScreen onOpen={(id) => navigate(`/bookings/${id}`)} />} />
        <Route path="bookings/:id" element={<BookingRoute />} />
        <Route path="bookings/:id/pass" element={<PassRoute />} />
        <Route path="inbox" element={<EmptyState icon="chat" title={t('inbox.emptyTitle')} body={t('inbox.emptyBody')} />} />
        <Route path="me" element={<MeScreen onLoggedOut={() => navigate('/login', { replace: true })} />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
