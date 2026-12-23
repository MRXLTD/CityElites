import { t, wordmarkParts } from '@collabhub/i18n';
import {
  BookingScreen,
  CardScreen,
  CardSettingsScreen,
  BookingsScreen,
  DiscoverScreen,
  HomeScreen,
  InboxScreen,
  ThreadScreen,
  useUnread,
  InvitationScreen,
  ActivateScreen,
  JoinScreen,
  LoginScreen,
  LoginLinkScreen,
  LandingScreen,
  HowItWorksScreen,
  AboutScreen,
  ContactScreen,
  type SiteNav,
  ForgotPasswordScreen,
  ResetPasswordScreen,
  MeScreen,
  ReceivedScreen,
  PendingScreen,
  WelcomeScreen,
  useMe,
  useLogout,
  ActivityScreen,
  AccountScreen,
  LeaveScreen,
  SupportScreen,
  SupportNewScreen,
  SupportThreadScreen,
  ProfileScreen,
  CollaborateStrip,
  SettingsScreen,
  useNotifications,
} from '@collabhub/features';
import { AppShell, Avatar, Skeleton, Wordmark, requestTiltPermission, useTheme, type AppearanceMode, type NavItem } from '@collabhub/ui';
import { lazy, Suspense, useEffect, useRef, type ReactNode } from 'react';
import { Navigate, Outlet, Route, Routes, useLocation, useNavigate, useNavigationType, useParams, useSearchParams } from 'react-router';

// The brand screens are a separate chunk: creators never download them.
const DeskScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.DeskScreen })));
const InvitationsScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.InvitationsScreen })));
const HouseInvitationScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.HouseInvitationScreen })));
const BuilderScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.BuilderScreen })));
const ScanScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.ScanScreen })));
const ClubScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.ClubScreen })));
const LocationsScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.LocationsScreen })));
const Gallery = lazy(() => import('./gallery/Gallery').then((m) => ({ default: m.Gallery })));

const nav: NavItem[] = [
  { href: '/', label: t('nav.home'), icon: 'home' },
  { href: '/discover', label: t('nav.discover'), icon: 'compass' },
  { href: '/bookings', label: t('nav.bookings'), icon: 'calendar' },
  { href: '/inbox', label: t('nav.inbox'), icon: 'chat' },
  { href: '/me', label: t('nav.me'), icon: 'user' },
];

const brandNav: NavItem[] = [
  { href: '/', label: t('house.nav.desk'), icon: 'home' },
  { href: '/club', label: t('club.nav'), icon: 'crown' },
  { href: '/invitations', label: t('house.nav.invitations'), shortLabel: t('house.nav.invitationsShort'), icon: 'star' },
  { href: '/requests', label: t('house.nav.requests'), icon: 'users' },
  { href: '/inbox', label: t('house.nav.inbox'), icon: 'chat' },
  { href: '/house', label: t('house.nav.house'), icon: 'user' },
];

const secondary: NavItem[] = [
  { href: '/activity', label: t('nav.activity'), icon: 'bell' },
  { href: '/settings', label: t('nav.settings'), icon: 'gear' },
];

const SPA = ['/club', '/card', '/discover', '/bookings', '/requests', '/inbox', '/invitations', '/activity', '/settings', '/scan', '/me', '/house'];

/** In-app paths navigate in place; anything else (legacy pages) is a full load. */
function useOpenUrl() {
  const navigate = useNavigate();
  return (url: string) => {
    const path = url.replace(/^https?:\/\/[^/]+/, '');
    // Old numeric links (/bookings/12) go through the server, which redirects them to codes.
    const numeric = /\/\d+(\/|$|\?)/.test(path);
    const member = /^\/[a-z0-9-]+$/.test(path);
    if (!numeric && (path === '/' || member || SPA.some((p) => path === p || path.startsWith(`${p}/`)))) navigate(path);
    else window.location.assign(url);
  };
}

/**
 * The look belongs to the account: signed in, the member's saved mode and
 * accent; signed out (logout, an ended session, a guest), the default look,
 * whoever used this browser before. Runs on every page, the public ones too.
 */
function AppearanceFollowsAccount() {
  const me = useMe();
  const { setAppearance } = useTheme();
  const signedOut = me.isSuccess && !me.data;
  const mode = me.data?.theme_mode as AppearanceMode | undefined;
  const accent = me.data?.accent_color;

  useEffect(() => {
    if (signedOut) setAppearance(null);
    else if (mode && accent) setAppearance({ mode, accent });
  }, [signedOut, mode, accent, setAppearance]);

  return null;
}

/** Chimes on new messages. */
function AccountEffects() {
  const me = useMe();
  const unread = useUnread();
  const seen = useRef<number | null>(null);

  useEffect(() => {
    const n = unread.data ?? 0;
    if (seen.current !== null && n > seen.current && me.data?.notification_sound_enabled) {
      void new Audio('/gfx/sounds/chime-chat.mp3').play().catch(() => undefined);
    }
    seen.current = n;
  }, [unread.data, me.data?.notification_sound_enabled]);

  return null;
}

/** Public codes in URLs: five capital letters (see App\\Support\\PublicCode). */
const codeParam = (v: string | undefined) => (v ?? '').toUpperCase();

function Splash() {
  return (
    <div className="bg-backdrop min-h-dvh p-5">
      <Skeleton className="mt-24 h-40 rounded-xl" />
    </div>
  );
}

/** Admins have their own app at /admin (server-rendered): a full page load hands them over, as a reload would. */
function AdminHandoff() {
  useEffect(() => {
    window.location.replace('/admin');
  }, []);
  return <Splash />;
}

/** The public pages' links: the menu, the join buttons and log in. */
function useSiteNav(): SiteNav {
  const navigate = useNavigate();
  const navType = useNavigationType();
  const { pathname } = useLocation();
  // A new public page opens at its top; Back keeps the place.
  useEffect(() => {
    if (navType !== 'POP') window.scrollTo(0, 0);
  }, [pathname, navType]);
  return { onNavigate: (path) => navigate(path), onJoin: () => navigate('/join'), onJoinBrand: () => navigate('/join/brand'), onLogin: () => navigate('/login') };
}

function Landing() {
  return <LandingScreen {...useSiteNav()} />;
}

/** A public page for guests and members alike. */
function SitePage({ page }: { page: 'how' | 'about' | 'contact' }) {
  const nav = useSiteNav();
  return page === 'how' ? <HowItWorksScreen {...nav} /> : page === 'about' ? <AboutScreen {...nav} /> : <ContactScreen {...nav} />;
}

function JoinRoute() {
  const navigate = useNavigate();
  const location = useLocation();
  // Old links (/join?as=brand) still land on the brand page.
  const as = location.pathname === '/join/brand' || new URLSearchParams(location.search).get('as') === 'brand' ? 'brand' : 'creator';
  // From a profile's "Collaborate" strip: members who log in, and brands who register,
  // come back to it; a creator's application does not (user decision 2026-12-19).
  const back = returnPath(location.search);
  return <JoinScreen key={as} type={as} onSent={() => navigate('/join/received')} onRegistered={() => navigate(back ?? '/', { replace: true })} onLogin={() => navigate('/login', { state: back ? { from: back } : undefined })} />;
}

/** A same-site path from ?return=, never another site. */
function returnPath(search: string): string | null {
  const r = new URLSearchParams(search).get('return');
  return r && r.startsWith('/') && !r.startsWith('//') ? r : null;
}

function RequireAuth({ children }: { children: ReactNode }) {
  const me = useMe();
  const location = useLocation();
  if (me.isPending) return <Splash />;
  // Guests at the front door get the landing page; anywhere else, log in first.
  if (!me.data) {
    if (location.pathname === '/') return <Landing />;
    // Profiles are public (user decision 2026-12-18): a guest at /{username} sees it.
    if (isProfilePath(location.pathname)) return <GuestProfile />;
    return <Navigate to="/login" state={{ from: location.pathname }} replace />;
  }
  if (me.data.account_type !== 'influencer' && me.data.account_type !== 'brand') return <AdminHandoff />;
  if (!me.data.approved) return <Pending />;
  return children;
}

/** A single segment that is no page of the app: a member's profile. */
function isProfilePath(path: string) {
  const m = /^\/([A-Za-z0-9-]+)\/?$/.exec(path);
  return !!m && !SPA.includes(`/${m[1]}`);
}

/** The site's pages, as the guest's menu on a public profile. */
const siteNav: NavItem[] = [
  { href: '/', label: t('site.nav.home'), icon: 'home' },
  { href: '/how-it-works', label: t('site.nav.how'), icon: 'list' },
  { href: '/about', label: t('site.nav.about'), icon: 'star' },
  { href: '/contact', label: t('site.nav.contact'), icon: 'mail' },
];

/**
 * A public profile for guests (user decision 2026-12-18): the app's shell with
 * the site's menu, "Log in" where members have My Card, and a sticky bar on
 * the marquee video: a creator's leads brands to join, a brand's leads
 * creators to apply.
 */
function GuestProfile() {
  const navigate = useNavigate();
  const username = useLocation().pathname.replace(/^\/|\/$/g, '');
  return (
    <AppShell
      items={siteNav}
      current=""
      onNavigate={(href) => navigate(href)}
      brand={<Wordmark {...wordmarkParts()} />}
      brandMark={<Wordmark compact {...wordmarkParts()} />}
      navLabel={t('site.nav.label')}
      routeKey={username}
      action={{ label: t('site.login'), icon: 'user', onClick: () => navigate('/login', { state: { from: `/${username}` } }) }}
      footer={<CollaborateStrip username={username} onCollaborate={(type) => navigate(`${type === 'brand' ? '/join' : '/join/brand'}?return=${encodeURIComponent(`/${username}`)}`)} />}
    >
      <ProfileScreen
        username={username}
        onBack={() => navigate('/')}
        onOpenItem={() => navigate('/login', { state: { from: `/${username}` } })}
        onResolved={(u) => navigate(`/${u}`, { replace: true })}
        guest
      />
    </AppShell>
  );
}

/** Not approved yet: the only screen there is. */
function Pending() {
  const navigate = useNavigate();
  return <PendingScreen onLoggedOut={() => navigate('/login', { replace: true })} onContact={() => navigate('/contact')} />;
}

function Shell() {
  const location = useLocation();
  const navigate = useNavigate();
  const me = useMe();
  const logout = useLogout();
  const isBrand = me.data?.account_type === 'brand';
  const unread = useUnread();
  const notes = useNotifications();
  // Me is the creator's own profile (user decision 2026-12-19); its settings live under Settings.
  const mine = me.data && !isBrand ? `/${me.data.username}` : '/me';
  const items = (isBrand ? brandNav : nav).map((n) => (n.href === '/inbox' ? { ...n, badge: (unread.data ?? 0) > 0 } : n.href === '/me' ? { ...n, href: mine } : n));
  const more = secondary.map((n) => (n.href === '/activity' ? { ...n, badge: (notes.data?.unread ?? 0) > 0 } : n));
  // The floating Scan button would cover the composer in a thread. On /scan it stays (no jump) and closes the scanner.
  const hideAction = location.pathname === '/card' || location.pathname.startsWith('/inbox/') || /^\/me\/support\/T/.test(location.pathname);
  const scanning = location.pathname === '/scan';
  const current = [...items, ...more].find((n) => n.href !== '/' && location.pathname.startsWith(n.href))?.href ?? '/';
  // Sheets over a list keep the list's key, so opening one does not replay the page transition.
  const routeKey = location.pathname.replace(/^\/discover\/[A-Z]{5}$/, '/discover');
  // A new page starts at the top; Back (POP) keeps the browser's own position.
  const navType = useNavigationType();
  const arrivedBy = useRef(navType);
  arrivedBy.current = navType;
  useEffect(() => {
    // Only a new page: a sheet over a list changes the address and the way of arriving, not the page.
    if (arrivedBy.current !== 'POP') window.scrollTo(0, 0);
  }, [routeKey]);
  return (
    <AppShell
      items={items}
      secondaryItems={more}
      current={current}
      onNavigate={(href) => navigate(href)}
      brand={<Wordmark {...wordmarkParts()} />}
      brandMark={<Wordmark compact {...wordmarkParts()} />}
      navLabel={t('nav.label')}
      routeKey={routeKey}
      account={me.data ? { name: isBrand ? me.data.display_name : me.data.name, detail: me.data.email, avatar: <Avatar name={isBrand ? me.data.display_name : me.data.name} src={me.data.image_url ?? undefined} size="sm" />, href: isBrand ? '/house' : mine, logout: { label: t('auth.logout'), pending: logout.isPending, onClick: () => logout.mutate(undefined, { onSuccess: () => navigate('/login', { replace: true }) }) } } : undefined}
      action={
        hideAction || !me.data
          ? undefined
          : isBrand
            ? {
                label: t('house.scan'),
                icon: 'scan',
                onClick: () => (scanning ? (location.key !== 'default' ? navigate(-1) : navigate('/')) : navigate('/scan')),
              }
            : {
                label: t('card.nav'),
                icon: 'card',
                // iPhone shares motion (the card's shimmer follows the phone) only when asked from a tap.
                onClick: () => {
                  void requestTiltPermission();
                  navigate('/card');
                },
              }
      }
    >
      <AccountEffects />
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

/** Activate your card; the welcome email's button brings the number (and the app's scheme). */
function Activate() {
  const navigate = useNavigate();
  const { number = '' } = useParams();
  const [params] = useSearchParams();
  return <ActivateScreen initialNumber={number} app={params.get('app')} onDone={() => navigate('/', { replace: true })} onLogin={() => navigate('/login')} />;
}

/** The emailed one-time sign-in link. */
function LoginLink() {
  const navigate = useNavigate();
  const { token = '' } = useParams();
  const [params] = useSearchParams();
  return <LoginLinkScreen token={token} app={params.get('app')} onDone={() => navigate('/', { replace: true })} onLogin={() => navigate('/login', { replace: true })} />;
}

function Login() {
  const navigate = useNavigate();
  const location = useLocation();
  const from = (location.state as { from?: string } | null)?.from ?? returnPath(location.search) ?? '/';
  return <LoginScreen onDone={() => navigate(from, { replace: true })} onForgot={() => navigate('/password/forgot')} onActivate={() => navigate('/activate')} />;
}

/**
 * Back to wherever the member came from (a thread, Home, a notification);
 * the list when the page was opened directly (a link, a reload).
 */
function useBack() {
  const navigate = useNavigate();
  const location = useLocation();
  return (fallback: string) => () => (location.key !== 'default' ? navigate(-1) : navigate(fallback));
}

function HouseInvitationRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const back = useBack();
  return <HouseInvitationScreen code={code} onBack={back('/invitations')} onRequests={() => navigate('/requests')} />;
}

function RequestRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const back = useBack();
  return <BookingScreen code={code} onBack={back('/requests')} onPass={() => undefined} onOpenProfile={(u) => navigate(`/${u}`)} onConversation={() => navigate(`/inbox/${code}`)} />;
}

function InboxRoute() {
  const navigate = useNavigate();
  return <InboxScreen onOpen={(code) => navigate(`/inbox/${code}`)} />;
}

function SupportRoute() {
  const navigate = useNavigate();
  const back = useBack();
  return <SupportScreen onBack={back('/settings')} onNew={() => navigate('/me/support/new')} onOpen={(code) => navigate(`/me/support/${code}`)} />;
}

function SupportTicketRoute() {
  const code = codeParam(useParams().code);
  const back = useBack();
  return <SupportThreadScreen code={code} onBack={back('/me/support')} />;
}

function ThreadRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const me = useMe();
  const booking = me.data?.account_type === 'brand' ? `/requests/${code}` : `/bookings/${code}`;
  const back = useBack();
  return <ThreadScreen code={code} onBack={back('/inbox')} onOpenBooking={() => navigate(booking)} onOpenProfile={(u) => navigate(`/${u}`)} />;
}

function ResetRoute() {
  const token = useParams().token ?? '';
  const location = useLocation();
  const navigate = useNavigate();
  const email = new URLSearchParams(location.search).get('email') ?? '';
  return <ResetPasswordScreen token={token} email={email} onDone={() => navigate('/', { replace: true })} onForgot={() => navigate('/password/forgot')} />;
}

function WelcomeRoute() {
  const token = useParams().token ?? '';
  const navigate = useNavigate();
  return <WelcomeScreen token={token} onDone={() => navigate('/', { replace: true })} />;
}

/**
 * Discover, and /discover/:code as a drawer over it (the original apply
 * sheet). One route for both: with two, opening or closing the drawer
 * rebuilt the whole page underneath (map, list, scroll), which jerked.
 */
function DiscoverRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  // Closing goes back to the list it was opened from; opened from elsewhere, it closes onto the list.
  const fromList = useRef(false);
  useEffect(() => {
    if (!code) fromList.current = true;
  }, [code]);
  return (
    <>
      <DiscoverScreen onOpen={(next) => navigate(`/discover/${next}`, { replace: code !== '' })} />
      {code ? (
        <InvitationScreen
          sheet
          code={code}
          onBack={() => (fromList.current ? navigate(-1) : navigate('/discover', { replace: true }))}
          onBooked={(c) => navigate(`/bookings/${c}`)}
          onOpenBrand={(u) => navigate(`/${u}`)}
        />
      ) : null}
    </>
  );
}

function DeskRoute() {
  const navigate = useNavigate();
  const open = useOpenUrl();
  return (
    <DeskScreen
      onOpenRequest={(code) => navigate(`/requests/${code}`)}
      onSeeRequests={() => navigate('/requests')}
      onScan={() => navigate('/scan')}
      onSetup={() => navigate('/house/locations')}
      onOpenInvitation={(code) => navigate(`/invitations/${code}`)}
      onActivity={() => navigate('/activity')}
      onOpenUrl={open}
    />
  );
}

/** Opens My Card, the visit pass. iPhone shares motion (the card's shimmer) only when asked from a tap. */
function useShowCard() {
  const navigate = useNavigate();
  return () => {
    void requestTiltPermission();
    navigate('/card');
  };
}

function HomeRoute() {
  const navigate = useNavigate();
  const open = useOpenUrl();
  const showCard = useShowCard();
  return (
    <HomeScreen
      onOpenBooking={(code) => navigate(`/bookings/${code}`)}
      onBrowse={() => navigate('/discover')}
      onPass={showCard}
      onOpenInvitation={(code) => navigate(`/discover/${code}`)}
      onBookings={(scope) => navigate(`/bookings?scope=${scope}`)}
      onActivity={() => navigate('/activity')}
      onOpenUrl={open}
    />
  );
}

function ProfileRoute() {
  const username = useParams().username ?? '';
  const navigate = useNavigate();
  return (
    <ProfileScreen
      username={username}
      onBack={() => navigate(-1)}
      onOpenItem={(code) => navigate(`/discover/${code}`)}
      onEdit={() => navigate('/me/account')}
      onSettings={() => navigate('/settings')}
      onResolved={(u) => navigate(`/${u}`, { replace: true })}
    />
  );
}

/** /me: a creator's own profile; /house: a brand's list (user decision 2026-12-19). */
function MeRoute() {
  const me = useMe();
  if (me.data && me.data.account_type !== 'brand') return <Navigate to={`/${me.data.username}`} replace />;
  return <SettingsListRoute />;
}

/** /settings: Recent Activity, Your profile, Card settings, App settings, Member Support. */
function SettingsListRoute({ title }: { title?: string }) {
  const navigate = useNavigate();
  const me = useMe();
  return (
    <MeScreen
      title={title}
      showAccount={me.data?.account_type === 'brand' && !title}
      onLoggedOut={() => navigate('/login', { replace: true })}
      onSettings={() => navigate('/settings/app')}
      onActivity={() => navigate('/activity')}
      onAccount={() => navigate('/me/account')}
      onProfile={(u) => navigate(`/${u}`)}
      onLocations={() => navigate('/house/locations')}
      onCardSettings={() => navigate('/me/card')}
      onSupport={() => navigate('/me/support')}
    />
  );
}

function ActivityRoute() {
  const open = useOpenUrl();
  return <ActivityScreen onOpen={open} />;
}

function BookingRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const back = useBack();
  const showCard = useShowCard();
  return <BookingScreen code={code} onBack={back('/bookings')} onPass={showCard} onOpenProfile={(u) => navigate(`/${u}`)} onConversation={() => navigate(`/inbox/${code}`)} />;
}

/** The Member card is the pass now: old pass links open it. */
function PassRoute() {
  return <Navigate to="/card" replace />;
}

export function App() {
  const navigate = useNavigate();
  return (
    <>
      <AppearanceFollowsAccount />
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="/login/link/:token" element={<LoginLink />} />
        <Route path="/activate" element={<Activate />} />
        <Route path="/activate/:number" element={<Activate />} />
        <Route path="/how-it-works" element={<SitePage page="how" />} />
        <Route path="/about" element={<SitePage page="about" />} />
        <Route path="/contact" element={<SitePage page="contact" />} />
        <Route path="/join" element={<JoinRoute />} />
        <Route path="/join/brand" element={<JoinRoute />} />
        <Route path="/join/received" element={<ReceivedScreen onBack={() => navigate('/login')} />} />
        <Route path="/welcome/:token" element={<WelcomeRoute />} />
        <Route path="/password/forgot" element={<ForgotPasswordScreen onBack={() => navigate('/login')} onDone={() => navigate('/', { replace: true })} />} />
        <Route path="/password/reset/:token" element={<ResetRoute />} />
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
          <Route index element={<Role brand={<DeskRoute />} creator={<HomeRoute />} />} />
          <Route path="discover/:code?" element={<DiscoverRoute />} />
          <Route path="bookings" element={<BookingsScreen onOpen={(code) => navigate(`/bookings/${code}`)} onBrowse={() => navigate('/discover')} />} />
          <Route path="bookings/:code" element={<BookingRoute />} />
          <Route path="bookings/:code/pass" element={<PassRoute />} />
          <Route path="inbox" element={<InboxRoute />} />
          <Route path="inbox/:code" element={<ThreadRoute />} />
          <Route path="invitations" element={<InvitationsScreen onOpen={(code) => navigate(`/invitations/${code}`)} onNew={() => navigate('/invitations/new')} />} />
          <Route path="invitations/new" element={<BuilderScreen onBack={() => navigate('/invitations')} onPublished={(code) => navigate(`/invitations/${code}`, { replace: true })} />} />
          <Route path="invitations/:code" element={<HouseInvitationRoute />} />
          <Route path="requests" element={<BookingsScreen side="brand" onOpen={(code) => navigate(`/requests/${code}`)} />} />
          <Route path="requests/:code" element={<RequestRoute />} />
          <Route path="scan" element={<ScanScreen onBack={() => navigate('/')} onOpenProfile={(code) => navigate(`/${code}`)} />} />
          <Route path="club" element={<Role brand={<ClubScreen onOpen={(u) => navigate(`/${u}`)} />} creator={<Navigate to="/" replace />} />} />
          <Route path="card" element={<Role brand={<Navigate to="/" replace />} creator={<CardScreen onClose={() => (window.history.length > 1 ? navigate(-1) : navigate('/'))} />} />} />
          <Route path="house" element={<MeRoute />} />
          <Route path="house/locations" element={<LocationsScreen onBack={() => navigate('/house')} onAccount={() => navigate('/me/account')} />} />
          <Route path="me" element={<MeRoute />} />
          <Route path="me/card" element={<Role brand={<Navigate to="/house" replace />} creator={<CardSettingsScreen onBack={() => navigate(-1)} onOpenCard={() => { void requestTiltPermission(); navigate('/card'); }} />} />} />
          <Route path="me/account" element={<AccountScreen onBack={() => navigate(-1)} onLeave={() => navigate('/me/leave')} onViewProfile={(u) => navigate(`/${u}`)} />} />
          <Route path="me/leave" element={<LeaveScreen onBack={() => navigate(-1)} onLeft={() => navigate('/login', { replace: true })} />} />
          <Route path="me/support" element={<SupportRoute />} />
          <Route path="me/support/new" element={<SupportNewScreen onBack={() => navigate(-1)} onOpened={(code) => navigate(`/me/support/${code}`, { replace: true })} />} />
          <Route path="me/support/:code" element={<SupportTicketRoute />} />
          <Route path="activity" element={<ActivityRoute />} />
          <Route path="settings" element={<SettingsListRoute title={t('nav.settings')} />} />
          <Route path="settings/app" element={<SettingsScreen onBack={() => navigate(-1)} />} />
          {/* Members live at the root: /marex. Static paths above always win. */}
          <Route path=":username" element={<ProfileRoute />} />
        </Route>
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </>
  );
}
