import { t, wordmarkParts } from '@collabhub/i18n';
import {
  BookingScreen,
  OpenScreen,
  cameFromApp,
  inDrawer,
  keepDrawer,
  keepApp,
  PastCollaborationScreen,
  PastScreen,
  CardScreen,
  CardSettingsScreen,
  BookingsScreen,
  DiscoverScreen,
  HomeScreen,
  DeskLoading,
  InboxScreen,
  NotificationsScreen,
  ThreadScreen,
  useCard,
  useKeepForOffline,
  useMissing,
  useOnline,
  useUnread,
  playChime,
  InvitationScreen,
  ActivateScreen,
  JoinScreen,
  LoginScreen,
  LoginSheet,
  LoginLinkScreen,
  LandingScreen,
  HowItWorksScreen,
  DownloadScreen,
  AboutScreen,
  ContactScreen,
  LegalScreen,
  LinksProvider,
  type LegalPage,
  type SiteNav,
  ForgotPasswordScreen,
  ResetPasswordScreen,
  MeScreen,
  RequestAccessScreen,
  PendingScreen,
  SuspendedScreen,
  DeclinedScreen,
  SetupScreen,
  WelcomeBackScreen,
  WelcomeScreen,
  AwayScreen,
  useAccountLanguage,
  useAway,
  useMe,
  atHome,
  hasLoggedOut,
  useLogout,
  AccountScreen,
  EditAboutScreen,
  LeaveScreen,
  SupportScreen,
  SupportThreadScreen,
  ProfileScreen,
  CollaborateStrip,
  SettingsScreen,
  PlanScreen,
  PrivacyScreen,
  EmailsOffScreen,
  BrandSheet,
  TeamInviteScreen,
  errorMessage,
  shownBrand,
  useChooseBrand,
  useRefused,
} from '@collabhub/features';
import { OfflineNote, AppShell, Avatar, BarButton, PageHeader, Skeleton, SkeletonCard, Wordmark, requestTiltPermission, usePhone, useTheme, useToast, type AppearanceMode, type NavItem } from '@collabhub/ui';
import { useQueryClient } from '@tanstack/react-query';
import { Fragment, lazy, Suspense, useCallback, useEffect, useRef, useState, type ComponentType, type ReactNode, useLayoutEffect } from 'react';
import { Navigate, Outlet, Route, Routes, useLocation, useNavigate, useNavigationType, useParams, useSearchParams } from 'react-router';

// The brand screens are a separate chunk: creators never download them.
const DeskScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.DeskScreen })));
const InvitationsScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.InvitationsScreen })));
const HouseInvitationScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.HouseInvitationScreen })));
const BuilderScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.BuilderScreen })));
const EditInvitationScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.EditInvitationScreen })));
const ScanScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.ScanScreen })));
const ClubScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.ClubScreen })));
const ContentScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.ContentScreen })));
const LocationsScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.LocationsScreen })));
const TeamScreen = lazy(() => import('@collabhub/features/house').then((m) => ({ default: m.TeamScreen })));
const Gallery = lazy(() => import('./gallery/Gallery').then((m) => ({ default: m.Gallery })));

const nav: NavItem[] = [
  { href: '/', label: t('nav.home'), icon: 'home' },
  { href: '/discover', label: t('nav.discover'), icon: 'compass' },
  { href: '/bookings', label: t('nav.bookings'), icon: 'calendar' },
  { href: '/inbox', label: t('nav.inbox'), icon: 'chat' },
  { href: '/me', label: t('nav.me'), icon: 'user' },
];

/** On phones Discover is the middle tab (user decision 2026-12-26). */
const phoneNav: NavItem[] = ['/', '/bookings', '/discover', '/inbox', '/me'].flatMap((href) => nav.filter((i) => i.href === href));

const brandNav: NavItem[] = [
  { href: '/', label: t('nav.home'), icon: 'home' },
  { href: '/club', label: t('club.nav'), icon: 'logo' },
  { href: '/invitations', label: t('house.nav.invitations'), icon: 'envelope' },
  { href: '/requests', label: t('nav.bookings'), icon: 'calendar' },
  { href: '/inbox', label: t('house.nav.inbox'), icon: 'chat' },
  { href: '/me', label: t('nav.me'), icon: 'user' },
];

/** Phones open the Club from its card on Home, as the iPhone does (user decision 2026-12-30). */
const brandPhoneNav = brandNav.filter((i) => i.href !== '/club');

const secondary: NavItem[] = [
  { href: '/settings', label: t('nav.settings'), icon: 'gear' },
];

const SPA = ['/club', '/card', '/discover', '/bookings', '/requests', '/inbox', '/invitations', '/settings', '/scan', '/me', '/house', '/notifications', '/past', '/open'];

/** In-app paths navigate in place; anything else (legacy pages) is a full load. */
function useOpenUrl() {
  const navigate = useNavigate();
  return (url: string) => {
    const path = url.replace(/^https?:\/\/[^/]+/, '');
    // Old numeric links (/bookings/12) go through the server, which redirects them to codes.
    const numeric = /\/\d+(\/|$|\?)/.test(path);
    const member = /^\/[a-z0-9-]+$/.test(path);
    if (!numeric && (path === '/' || member || SPA.some((p) => path === p || path.startsWith(`${p}/`) || path.startsWith(`${p}?`)))) navigate(path);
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

/**
 * A link may lead to something of another brand of the same login (an email, a
 * notification, a second window): the app changes over by itself and says so.
 * Taken out of the team meanwhile: it asks again who is signed in, and shows
 * the brand that is left.
 */
function FollowsBrand() {
  const qc = useQueryClient();
  const { mutateAsync: choose } = useChooseBrand();
  const toast = useToast();
  const busy = useRef(false);
  useRefused(
    useCallback(
      (error) => {
        // Every request of a page is refused at once: one answer is enough.
        if (busy.current) return;
        busy.current = true;
        const { brand, name } = (error.context ?? {}) as { brand?: string; name?: string };
        const change = error.code === 'other_brand' && brand ? choose(brand).then(() => toast.show(t('brands.now', { name: name ?? '' }))) : qc.invalidateQueries({ queryKey: ['me'] });
        change.catch((e: unknown) => toast.show(errorMessage(e), 'error')).finally(() => (busy.current = false));
      },
      [qc, choose, toast],
    ),
  );
  return null;
}

/** Without internet: says so, and keeps what is loaded for then. */
function WorksOffline() {
  const me = useMe();
  const { refetch } = me;
  const toast = useToast();
  const online = useOnline();
  const missing = useMissing();
  const told = useRef(false);
  useKeepForOffline(me.data, useCallback(() => void refetch(), [refetch]));
  // Not before they are in: a card that was fetched no longer activates from the welcome email.
  const isCreator = me.data?.account_type === 'influencer' && me.data.approved && !me.data.suspended && !me.data.welcome && me.data.setup.length === 0;
  const signedIn = !!me.data;

  useEffect(() => {
    if (online && told.current) {
      told.current = false;
      toast.show(t('offline.back'));
    }
    if (online || !signedIn) return;
    // One lost request is no lost connection.
    const later = window.setTimeout(() => {
      told.current = true;
      toast.show(t('offline.now'), 'info');
    }, 2500);
    return () => window.clearTimeout(later);
  }, [online, signedIn, toast]);

  return (
    <>
      {isCreator ? <CardAtHand /> : null}
      {missing ? <OfflineNote>{t('offline.missing')}</OfflineNote> : null}
    </>
  );
}

/** My Card always opens, also when it was never opened before. */
function CardAtHand() {
  useCard();
  return null;
}

/** One sound for what people write, another for everything else that happens (user decision 2026-12-30). */
function AccountEffects() {
  const me = useMe();
  const unread = useUnread();
  const seen = useRef<{ messages: number; updates: number } | null>(null);

  useEffect(() => {
    if (!unread.data) return;
    const { messages, support, updates } = unread.data;
    const now = { messages: messages + (support ?? 0), updates };
    const was = seen.current;
    seen.current = now;
    if (!was || !me.data?.notification_sound_enabled) return;
    const sound = now.messages > was.messages ? 'conversation' : now.updates > was.updates ? 'update' : null;
    if (sound) playChime(sound);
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

/** The public pages' links: the menu, the join buttons and log in. AppRouter dissolves one page into the next. */
function useSiteNav(): SiteNav {
  const navigate = useNavigate();
  return { onNavigate: (path) => navigate(path), onJoin: () => navigate('/join'), onJoinBrand: () => navigate('/join/brand'), onLogin: () => navigate('/login') };
}

function Landing() {
  return <LandingScreen {...useSiteNav()} />;
}

/** A public page for guests and members alike. */
function SitePage({ page }: { page: 'how' | 'download' | 'about' | 'contact' }) {
  const nav = useSiteNav();
  const Screen = { how: HowItWorksScreen, download: DownloadScreen, about: AboutScreen, contact: ContactScreen }[page];
  return <Screen {...nav} />;
}

/** The terms and the privacy policy: public, and a member's too. */
function Legal({ page }: { page: LegalPage }) {
  return <LegalScreen page={page} {...useSiteNav()} />;
}

function JoinRoute() {
  const navigate = useNavigate();
  const location = useLocation();
  // Old links (/join?as=brand) still land on the brand page.
  const as = location.pathname === '/join/brand' || new URLSearchParams(location.search).get('as') === 'brand' ? 'brand' : 'creator';
  // From a profile's "Collaborate" strip everybody comes back to it (user decision 2026-12-26):
  // at once, or a creator once they activate their card.
  const back = returnPath(location.search);
  // The link of a brand that brings in another one.
  const from = new URLSearchParams(location.search).get('from') ?? '';
  return <JoinScreen key={as} type={as} from={/^B[A-Z]{4}$/i.test(from) ? from : undefined} onIn={() => { if (back && as === 'creator') keepReturn(back, 30); navigate((as === 'brand' ? back : null) ?? '/', { replace: true }); }} onLogin={() => navigate(back ? loginFrom(back) : '/login')} />;
}

/** A path of this site, never another one's address. */
const ownPath = (r: string | null): string | null => (r && /^\/(?![/\\])/.test(r) ? r : null);

/** The path in ?return=. */
const returnPath = (search: string): string | null => ownPath(new URLSearchParams(search).get('return'));

const loginFrom = (path: string): string => `/login?return=${encodeURIComponent(path)}`;

/**
 * Where to go back to when the way in goes on in another tab or on another day, from an email:
 * a sign-in link, a new password, the card of a creator who applied. For so many days.
 */
const RETURN = 'return-to';
function keepReturn(path: string, days: number) {
  try { localStorage.setItem(RETURN, JSON.stringify({ path, until: Date.now() + days * 86_400_000 })); } catch { /* Home, then. */ }
}
function takeReturn(): string {
  try {
    const kept = JSON.parse(localStorage.getItem(RETURN) ?? 'null') as { path: string; until: number } | null;
    localStorage.removeItem(RETURN);
    return (kept && kept.until > Date.now() ? ownPath(kept.path) : null) ?? '/';
  } catch {
    return '/';
  }
}

function RequireAuth({ children }: { children: ReactNode }) {
  const me = useMe();
  const { away, busy, again } = useAway();
  const location = useLocation();
  const home = location.pathname === '/';
  useEffect(() => {
    if (home || me.data) atHome();
  }, [home, me.data]);
  if (away) return <AwayScreen busy={busy} onAgain={again} />;
  if (me.isPending) return <Splash />;
  // Guests at the front door get the landing page; anywhere else, log in first.
  if (!me.data) {
    if (home) return <Landing />;
    if (hasLoggedOut()) return <Navigate to="/" replace />;
    // Profiles are public (user decision 2026-12-18): a guest at /{username} sees it.
    if (isProfilePath(location.pathname)) return <GuestProfile />;
    const past = /^\/past\/([A-Za-z]{5})\/?$/.exec(location.pathname)?.[1];
    if (past) return <GuestPast code={past.toUpperCase()} />;
    return <Navigate to="/login" state={{ from: location.pathname }} replace />;
  }
  // Another brand of the same login begins with fresh pages: nothing of the last one stays.
  return <Fragment key={shownBrand() ?? ''}><Door>{children}</Door></Fragment>;
}

/** The way in, one door after the other (the iPhone's `Me.door`). */
function Door({ children }: { children: ReactNode }) {
  const me = useMe();
  const { pathname } = useLocation();
  if (!me.data) return <Splash />;
  if (me.data.suspended) return <Shut page={SuspendedScreen} />;
  if (me.data.declined !== null) return <Shut page={DeclinedScreen} />;
  if (!me.data.approved) return <Pending />;
  // A brand may be in the middle of its first invitation when the answer comes: it is welcomed on Home.
  if (me.data.welcome && (me.data.setup.length > 0 || pathname === '/')) return <WelcomeScreen />;
  if (me.data.setup.length > 0) return <Shut page={SetupScreen} />;
  if (me.data.welcome_back) return <WelcomeBackScreen />;
  return children;
}

/** A past collaboration is as public as the profiles it stands on. */
function GuestPast({ code }: { code: string }) {
  const navigate = useNavigate();
  const back = useBack();
  return (
    <GuestShell path={`/past/${code}`}>
      {(login) => <PastCollaborationScreen code={code} onBack={back('/')} onProfile={(u) => navigate(`/${u}`)} onInvitations={(u) => navigate(`/${u}`)} onMine={login} onHome={() => navigate('/')} onLogin={login} onAccess={() => navigate('/access')} />}
    </GuestShell>
  );
}

/** A single segment that is no page of the app: a member's profile. */
function isProfilePath(path: string) {
  const m = /^\/([A-Za-z0-9-]+)\/?$/.exec(path);
  return !!m && !SPA.includes(`/${m[1]}`);
}

/** The site's pages, as the guest's menu on a public profile. */
const siteNav = (): NavItem[] => [
  { href: '/', label: t('site.nav.home'), icon: 'home' },
  { href: '/how-it-works', label: t('site.nav.how'), icon: 'list' },
  { href: '/download', label: t('site.nav.download'), icon: 'download' },
  { href: '/about', label: t('site.nav.about'), icon: 'star' },
  { href: '/contact', label: t('site.nav.contact'), icon: 'mail' },
];

/**
 * What guests see with a menu beside it (user decision 2026-12-18): the app's shell with the
 * site's menu and "Log in" where members have My Card. Every way to log in from here opens a
 * window over the page (user decision 2026-12-31), and they stay on it.
 */
function GuestShell({ path, footer, children }: { path: string; footer?: (login: () => void) => ReactNode; children: (login: () => void) => ReactNode }) {
  const navigate = useNavigate();
  const [asking, setAsking] = useState(false);
  // Kept for a day, for whoever takes the email's link or sets a new password instead.
  const login = () => { keepReturn(path, 1); setAsking(true); };
  const leave = (to: string) => { setAsking(false); navigate(to); };
  return (
    <>
      <AppShell
        items={siteNav()}
        current=""
        onNavigate={(href) => navigate(href)}
        brand={<Wordmark {...wordmarkParts()} />}
        brandMark={<Wordmark compact {...wordmarkParts()} />}
        navLabel={t('site.nav.label')}
        routeKey={path}
        action={{ label: t('site.login'), icon: 'user', onClick: login }}
        footer={footer?.(login)}
      >
        {children(login)}
      </AppShell>
      <LoginSheet open={asking} onOpenChange={setAsking} onDone={() => void takeReturn()} onForgot={() => leave('/password/forgot')} onAccess={() => leave('/access')} />
    </>
  );
}

/** A public profile for guests, with a sticky bar on the marquee video that asks whether to log in or to sign up. */
function GuestProfile() {
  const navigate = useNavigate();
  const username = useLocation().pathname.replace(/^\/|\/$/g, '');
  return (
    <GuestShell path={`/${username}`} footer={(login) => <CollaborateStrip username={username} onLogin={login} onJoin={(as) => navigate(`${as === 'brand' ? '/join/brand' : '/join'}?return=${encodeURIComponent(`/${username}`)}`)} />}>
      {(login) => (
        <ProfileScreen
          username={username}
          onOpenItem={({ past }) => (past ? navigate(`/past/${past}`) : login())}
          onResolved={(u) => navigate(`/${u}`, { replace: true })}
          onLogin={login}
          onAccess={() => navigate('/access')}
          guest
        />
      )}
    </GuestShell>
  );
}

/** Not approved yet: the only screen there is. */
function Pending() {
  const navigate = useNavigate();
  return <PendingScreen onLoggedOut={() => navigate('/', { replace: true })} />;
}

/** Suspended, not taken or not set up yet: the only screen there is, at every address of the app. */
function Shut({ page: Page }: { page: ComponentType<{ onLoggedOut: () => void }> }) {
  const navigate = useNavigate();
  return <Page onLoggedOut={() => navigate('/', { replace: true })} />;
}

/** The menu item a page belongs to, in the sidebar and rail (Me is the profile, Settings has its own) and in the phone tab bar, where Me is the list with both (user decision 2026-12-26). */
function menuPlace(path: string, mine: string, isBrand: boolean): [side: string, tab: string] {
  if (path === mine || path === '/me') return [mine, '/settings'];
  const first = `/${path.split('/')[1] ?? ''}`;
  // Opened from Home.
  if (path === '/house/content') return ['/', '/'];
  // Your profile, card settings, locations, support and leaving are all opened from Settings.
  if (['/me', '/settings', '/house'].includes(first)) return ['/settings', '/settings'];
  if (first === '/scan' || first === '/card') return ['', ''];
  if (first === '/notifications') return ['/', '/'];
  if (first === '/past') return isBrand ? ['/club', '/'] : ['/discover', '/discover'];
  if (first === '/bookings' || first === '/requests') return isBrand ? ['/requests', '/requests'] : ['/bookings', '/bookings'];
  // Someone else's profile: a brand meets creators in the Club (on phones it is opened from Home), a creator finds brands in Discover.
  if (isBrand && !brandPhoneNav.some((n) => n.href === first)) return ['/club', '/'];
  return (isBrand ? brandPhoneNav : nav).some((n) => n.href === first) ? [first, first] : ['/discover', '/discover'];
}

/** The brands' pages come as files of their own: until they are there, the page's layout in grey, never one grey block. */
function Opening() {
  const navigate = useNavigate();
  const { pathname } = useLocation();
  if (pathname === '/') return <DeskLoading onBell={() => navigate('/notifications')} onProfile={() => navigate('/me')} />;
  return (
    <div className="mx-auto max-w-6xl">
      <PageHeader title="" loading />
      <div className="grid grid-cols-2 gap-3 px-5 md:px-8 lg:grid-cols-4">
        {[0, 1, 2, 3].map((i) => <SkeletonCard key={i} small />)}
      </div>
    </div>
  );
}

function Shell() {
  const location = useLocation();
  const navigate = useNavigate();
  const me = useMe();
  const logout = useLogout();
  const isBrand = me.data?.account_type === 'brand';
  const unread = useUnread();
  const several = isBrand && me.data?.several_brands === true;
  const [brands, setBrands] = useState(false);
  // Something new in another of their brands: Me leads there on phones (Settings), the foot of the sidebar on desktops.
  const elsewhere = (unread.data?.elsewhere ?? 0) > 0;
  // How many answers from our team wait: on Me (phones), on Settings beside the menu (user decision 2026-12-31).
  const answered = unread.data?.support ?? 0;
  // Beside the menu Me is the member's own profile, creators and brands alike; its settings live under Settings.
  const mine = me.data ? `/${me.data.username}` : '/me';
  const live = (n: NavItem): NavItem => (n.href === '/inbox' ? { ...n, badge: unread.data?.messages ?? 0 } : ['/bookings', '/requests'].includes(n.href) ? { ...n, badge: unread.data?.bookings ?? 0 } : n.href === '/me' ? { ...n, href: mine, badge: elsewhere } : n);
  // A brand's Scan is always in the rail and the sidebar; phones have it on the Desk, Invitations and Requests
  // (user decision 2026-12-25). A creator's My Card floats, except where it would cover the composer or itself.
  const hideAction = !isBrand && (location.pathname === '/card' || location.pathname.startsWith('/inbox/'));
  const scanning = location.pathname === '/scan';
  const [current, currentTab] = menuPlace(location.pathname, mine, isBrand);
  // Sheets over a list keep the list's key, so opening one does not replay the page transition.
  useLayoutEffect(() => { trail[step()] = location.pathname; }, [location]);
  const leaveScan = useBack()('/');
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
      bare={inDrawer()}
      items={(isBrand ? brandNav : nav).map(live)}
      tabs={(isBrand ? brandPhoneNav : phoneNav).map(live).map((n) => (n.href === mine ? { ...n, href: '/settings', badge: answered || elsewhere } : n))}
      secondaryItems={secondary.map((n) => ({ ...n, badge: answered }))}
      current={current}
      currentTab={currentTab}
      onNavigate={(href) => navigate(href)}
      brand={<Wordmark {...wordmarkParts()} />}
      brandMark={<Wordmark compact {...wordmarkParts()} />}
      navLabel={t('nav.label')}
      routeKey={routeKey}
      account={me.data ? { name: me.data.display_name, detail: me.data.email, avatar: <Avatar name={me.data.display_name} src={me.data.image_url ?? undefined} size="sm" elite={me.data.elite} />, href: mine, change: several ? { label: t('brands.change'), badge: elsewhere, onClick: () => setBrands(true) } : undefined, logout: { label: t('auth.logout'), pending: logout.isPending, onClick: () => logout.mutate(undefined, { onSuccess: () => navigate('/', { replace: true }) }) } } : undefined}
      // Home has the card as a tile of its own (user decision 2026-12-26).
      floating={!isBrand && location.pathname !== '/'}
      action={
        hideAction || !me.data
          ? undefined
          : isBrand
            ? {
                label: t('house.scan'),
                icon: 'scan',
                onClick: () => (scanning ? leaveScan() : navigate('/scan')),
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
      {several ? <BrandSheet open={brands} onOpenChange={setBrands} onChanged={() => navigate('/', { replace: true })} /> : null}
      <Suspense fallback={<Opening />}>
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

/** The brand's team, locations, plan and About: not for its staff (user decision 2026-12-30). */
function Managers({ children }: { children: ReactNode }) {
  const me = useMe().data;
  return me?.account_type === 'brand' && me.access !== 'staff' ? children : <Navigate to="/settings" replace />;
}

/** The other side's page about the same booking or invitation (a forwarded link, a typed address). */
function OtherSide({ to }: { to: string }) {
  const { code = '' } = useParams();
  return <Navigate to={`${to}/${code}`} replace />;
}

/** Activate your card; the welcome email's button brings the number (and the app's scheme). */
function Activate() {
  const navigate = useNavigate();
  const { number = '' } = useParams();
  const [params] = useSearchParams();
  return <ActivateScreen initialNumber={number} app={params.get('app')} onDone={() => navigate(takeReturn(), { replace: true })} onLogin={() => navigate('/login')} />;
}

/** The emailed one-time sign-in link. */
function LoginLink() {
  const navigate = useNavigate();
  const { token = '' } = useParams();
  const [params] = useSearchParams();
  // From the app to one page of ours, already signed in: no question, and a way back there.
  const to = ownPath(params.get('to'));
  const app = params.get('app');
  return <LoginLinkScreen token={token} app={to ? null : app} onDone={() => { if (to && app) keepApp(app); if (to && params.has('drawer')) keepDrawer(); navigate(to ?? takeReturn(), { replace: true }); }} onLogin={() => navigate('/login', { replace: true })} />;
}

/** "Turn these emails off" at the foot of an email. */
function EmailsOff() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  return <EmailsOffScreen member={params.get('member') ?? ''} kind={params.get('kind') ?? ''} signature={params.get('signature') ?? ''} onSettings={() => navigate('/settings/app')} />;
}

function Login() {
  const navigate = useNavigate();
  const location = useLocation();
  const from = (location.state as { from?: string } | null)?.from ?? returnPath(location.search) ?? '/';
  // Kept for a day, for whoever takes the email's link or sets a new password instead.
  useEffect(() => { if (from !== '/') keepReturn(from, 1); }, [from]);
  return <LoginScreen onDone={() => { takeReturn(); navigate(from, { replace: true }); }} onForgot={() => navigate('/password/forgot')} onAccess={() => navigate('/access')} />;
}

/** Which page each step of this window's history was, as far as this visit knows. */
const trail: Record<number, string> = {};
/** React Router numbers the steps; a page opened directly is the first one. */
const step = () => (window.history.state as { idx?: number } | null)?.idx ?? 0;

/**
 * Back never leads nowhere (user decision 2026-12-30). The pages of Settings
 * always lead to the page above them (`above`); a booking, a conversation or
 * an invitation to wherever it was opened from, and when it was opened
 * directly (a link, a reload) to its list.
 */
function useBack() {
  const navigate = useNavigate();
  return (parent: string, above = false) => () => {
    const before = trail[step() - 1];
    if (above ? before === parent : before !== undefined) navigate(-1);
    else navigate(parent, { replace: true });
  };
}

/** `?from=EXXXX` repeats that invitation. */
function BuilderRoute() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const from = params.get('from') ?? '';
  return <BuilderScreen from={/^E[A-Z]{4}$/.test(from) ? from : undefined} onBack={() => navigate(from ? `/invitations/${from}` : '/invitations')} onPublished={(code) => navigate(`/invitations/${code}`, { replace: true })} />;
}

function HouseInvitationRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const back = useBack();
  return <HouseInvitationScreen code={code} onBack={back('/invitations')} onEdit={() => navigate(`/invitations/${code}/edit`)} onRequests={() => navigate('/requests?scope=requests')} onUpcoming={() => navigate('/requests?scope=upcoming')} onBooking={(c) => navigate(`/requests/${c}`)} onClub={() => navigate('/club')} onRepeat={() => navigate(`/invitations/new?from=${code}`)} onContent={() => navigate(`/house/content?invitation=${code}`)} />;
}

function EditInvitationRoute() {
  const code = codeParam(useParams().code);
  return <EditInvitationScreen code={code} onBack={useBack()(`/invitations/${code}`, true)} />;
}

function RequestRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const back = useBack();
  return <BookingScreen code={code} onBack={back('/requests')} onPass={() => undefined} onOpenProfile={(u) => navigate(`/${u}`)} onConversation={() => navigate(`/inbox/${code}`)} />;
}

/** What happened has a page of its own; notices from before 0.19.0 lead here with `?tab=updates`. */
function InboxRoute() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  return params.get('tab') === 'updates' ? <Navigate to="/notifications" replace /> : <InboxScreen onOpen={(code) => navigate(`/inbox/${code}`)} />;
}

/** Behind the bell on Home. */
function NotificationsRoute() {
  const navigate = useNavigate();
  return <NotificationsScreen onBack={useBack()('/')} onSettings={() => navigate('/settings/app')} onOpen={useOpenUrl()} />;
}

/** Settings → Member support: the conversations with our team, and a new request. */
function SupportRoute() {
  const navigate = useNavigate();
  return <SupportScreen onBack={useBack()('/settings', true)} onOpen={(code) => navigate(`/me/support/${code}`)} />;
}

function SupportThreadRoute() {
  return <SupportThreadScreen code={codeParam(useParams().code)} onBack={useBack()('/me/support', true)} />;
}

/** /inbox/CXXXX is a booking's conversation; one with our team (/inbox/TXXXX, 0.18) is under Settings again. */
function ConversationRoute() {
  const code = codeParam(useParams().code);
  return code.startsWith('T') ? <Navigate to={`/me/support/${code}`} replace /> : <ThreadRoute />;
}

function ThreadRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const me = useMe();
  const brand = me.data?.account_type === 'brand';
  const booking = brand ? `/requests/${code}` : `/bookings/${code}`;
  const back = useBack();
  return (
    <ThreadScreen
      code={code}
      onBack={back('/inbox')}
      onOpenBooking={() => navigate(booking)}
      onOpenProfile={(u) => navigate(`/${u}`)}
      onBlocked={() => navigate('/inbox', { replace: true })}
      onOpenOther={(c) => navigate(brand ? `/requests/${c}` : `/bookings/${c}`)}
    />
  );
}

function ResetRoute() {
  const token = useParams().token ?? '';
  const location = useLocation();
  const navigate = useNavigate();
  const email = new URLSearchParams(location.search).get('email') ?? '';
  return <ResetPasswordScreen token={token} email={email} onDone={() => navigate(takeReturn(), { replace: true })} onForgot={() => navigate('/password/forgot')} />;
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
      <DiscoverScreen onOpen={(next) => navigate(`/discover/${next}`, { replace: code !== '' })} onBrand={(username) => navigate(`/${username}`)} />
      {code ? (
        <InvitationScreen
          code={code}
          onBack={() => (fromList.current ? navigate(-1) : navigate('/discover', { replace: true }))}
          onBooked={(c) => navigate(`/bookings/${c}`)}
          onAsked={(c) => navigate(`/inbox/${c}`)}
          onOpenBrand={(u) => navigate(`/${u}`)}
          onOpenOther={(next) => navigate(`/discover/${next}`, { replace: true })}
        />
      ) : null}
    </>
  );
}

function DeskRoute() {
  const navigate = useNavigate();
  return (
    <DeskScreen
      onOpenRequest={(code) => navigate(`/requests/${code}`)}
      onSeeRequests={(scope) => navigate(`/requests?scope=${scope}`)}
      onScan={() => navigate('/scan')}
      onOpenInvitation={(code) => navigate(`/invitations/${code}`)}
      onClub={() => navigate('/club')}
      onContent={() => navigate('/house/content')}
      onProfile={() => navigate('/me')}
      onBell={() => navigate('/notifications')}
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
  const showCard = useShowCard();
  return (
    <HomeScreen
      onAccount={(block) => navigate(`/me/account?show=${block}`)}
      onOpenBooking={(code) => navigate(`/bookings/${code}`)}
      onBrowse={() => navigate('/discover')}
      onCard={showCard}
      onOpenInvitation={(code) => navigate(`/discover/${code}`)}
      onBookings={(scope) => navigate(scope === 'completed' ? '/bookings/past?status=completed' : `/bookings?scope=${scope}`)}
      onProfile={() => navigate('/me')}
      onBell={() => navigate('/notifications')}
    />
  );
}

function ProfileRoute() {
  const username = useParams().username ?? '';
  const navigate = useNavigate();
  const me = useMe();
  // A brand's own invitations open their management page; another brand's have none for it.
  const brand = me.data?.account_type === 'brand';
  const own = me.data?.username === username;
  return (
    <ProfileScreen
      username={username}
      // A collaboration of the past has a page for everybody; its two sides are led on to their own.
      onOpenItem={({ code, past }) => navigate(own && brand ? `/invitations/${code}` : past ? `/past/${past}` : brand ? `/${username}` : `/discover/${code}`)}
      onEdit={() => navigate('/me/account')}
      onWriteAbout={() => navigate('/me/about')}
      onResolved={(u) => navigate(`/${u}`, { replace: true })}
      onBlocked={() => navigate(brand ? '/club' : '/discover', { replace: true })}
      onOpenBooking={(code) => navigate(brand ? `/requests/${code}` : `/bookings/${code}`)}
      onInvited={(code) => navigate(`/inbox/${code}`)}
    />
  );
}

/** /me (and a brand's old /house): your own profile. */
function MeRoute() {
  const me = useMe();
  return me.data ? <Navigate to={`/${me.data.username}`} replace /> : <Splash />;
}

/** /settings, Me on phones: the profile, then Your profile, Manage team and Manage locations (brands), App settings, Card settings (creators) or Your plan (brands), Privacy & security, support. */
function SettingsListRoute() {
  const navigate = useNavigate();
  return (
    <MeScreen
      onLoggedOut={() => navigate('/', { replace: true })}
      onSettings={() => navigate('/settings/app')}
      onProfile={() => navigate('/me')}
      onAccount={() => navigate('/me/account')}
      onTeam={() => navigate('/house/team')}
      onLocations={() => navigate('/house/locations')}
      onPlan={() => navigate('/settings/plan')}
      onCardSettings={() => navigate('/me/card')}
      onPrivacy={() => navigate('/settings/privacy')}
      onSupport={() => navigate('/me/support')}
      onBrand={() => navigate('/', { replace: true })}
    />
  );
}

function TeamRoute() {
  const navigate = useNavigate();
  return <TeamScreen onBack={useBack()('/settings', true)} onLeave={() => navigate('/me/leave')} onSignedOut={() => navigate('/login', { replace: true })} />;
}

/** The link in the email that asks somebody into a brand's team. */
function TeamInviteRoute() {
  const token = useParams().token ?? '';
  const navigate = useNavigate();
  return <TeamInviteScreen token={token} onDone={() => navigate('/', { replace: true })} />;
}

function LeaveRoute() {
  const navigate = useNavigate();
  const back = useBack();
  // The site's Home (user decision 2026-12-31), or the app's for somebody who works for another brand too.
  return <LeaveScreen onBack={back('/me/account', true)} onLeft={() => navigate('/', { replace: true })} onOpenBooking={(code) => navigate(`/bookings/${code}`)} />;
}

/** In the menu from tablets up; on phones it is opened from Home and leads back there. */
function ClubRoute() {
  const navigate = useNavigate();
  const back = useBack()('/', true);
  return <ClubScreen onOpen={(u) => navigate(`/${u}`)} onBack={usePhone() ? back : undefined} />;
}

/** Everything creators delivered, opened from Home or from an invitation. */
function ContentRoute() {
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  return <ContentScreen invitation={params.get('invitation')} onInvitation={(code) => setParams(code ? { invitation: code } : {}, { replace: true })} onBack={useBack()('/')} onProfile={(u) => navigate(`/${u}`)} onBooking={(code) => navigate(`/requests/${code}`)} />;
}

function LocationsRoute() {
  return <LocationsScreen onBack={useBack()('/settings', true)} />;
}

/** Settings → Your plan. The payment provider sends them back to `?paid=cs_…`, `?changed=plan` or `?changed=1`. */
function PlanRoute() {
  const back = useBack();
  const [params, setParams] = useSearchParams();
  const paid = params.get('paid') ?? '';
  const returned = useCallback(() => setParams({}, { replace: true }), [setParams]);
  return <PlanScreen onBack={inDrawer() ? undefined : back('/settings', true)} paid={/^cs_\w+$/.test(paid) ? paid : undefined} changed={params.has('changed')} onReturned={returned} onApp={cameFromApp()} />;
}

function PrivacyRoute() {
  const navigate = useNavigate();
  return <PrivacyScreen onBack={useBack()('/settings', true)} onPage={(page) => navigate(`/${page}`)} />;
}

/** Bookings of both sides; a card's button opens the booking at that step. */
function BookingsRoute({ side }: { side: 'influencer' | 'brand' }) {
  const navigate = useNavigate();
  const brand = side === 'brand';
  const list = brand ? '/requests' : '/bookings';
  const showCard = useShowCard();
  return (
    <BookingsScreen
      side={side}
      onOpen={(code, step) => navigate(`${list}/${code}${step ? `?show=${step}` : ''}`)}
      onPast={() => navigate(`${list}/past`)}
      onBrowse={brand ? undefined : () => navigate('/discover')}
      onCard={brand ? undefined : showCard}
      onConversation={(code) => navigate(`/inbox/${code}`)}
      actions={brand ? <span className="md:hidden"><BarButton icon="scan" label={t('house.scan')} onClick={() => navigate('/scan')} /></span> : undefined}
    />
  );
}

/** What is over: the round button of Bookings. */
function PastRoute({ side }: { side: 'influencer' | 'brand' }) {
  const navigate = useNavigate();
  const list = side === 'brand' ? '/requests' : '/bookings';
  return <PastScreen side={side} onBack={useBack()(list, true)} onOpen={(code) => navigate(`${list}/${code}`)} />;
}

function PastCollaborationRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const me = useMe();
  const back = useBack();
  const mine = me.data?.account_type === 'brand' ? `/requests/${code}` : `/bookings/${code}`;
  return <PastCollaborationScreen code={code} onBack={back('/')} onProfile={(u) => navigate(`/${u}`)} onInvitations={(u) => navigate(`/${u}`)} onMine={() => navigate(mine)} onHome={() => navigate('/')} />;
}

/** The button of an email: `?to=` a page of ours, `&app=` the app's URL scheme. */
function OpenRoute() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const to = ownPath(params.get('to')) ?? '/';
  return <OpenScreen to={to} app={params.get('app')} login={params.get('login')} onWeb={useCallback(() => navigate(to, { replace: true }), [navigate, to])} />;
}

function BookingRoute() {
  const code = codeParam(useParams().code);
  const navigate = useNavigate();
  const back = useBack();
  const showCard = useShowCard();
  return <BookingScreen code={code} onBack={back('/bookings')} onPass={showCard} onOpenProfile={(u) => navigate(`/${u}`)} onConversation={() => navigate(`/inbox/${code}`)} onOpenInvitation={(other) => navigate(`/discover/${other}`)} />;
}

/** The Member card is the pass now: old pass links open it. */
function PassRoute() {
  return <Navigate to="/card" replace />;
}

function FollowsLanguage() {
  useAccountLanguage();
  return null;
}

export function App() {
  const navigate = useNavigate();
  const back = useBack();
  return (
    <LinksProvider go={navigate}>
      <AppearanceFollowsAccount />
      <FollowsBrand />
      <FollowsLanguage />
      <WorksOffline />
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="/login/link/:token" element={<LoginLink />} />
        <Route path="/emails/off" element={<EmailsOff />} />
        <Route path="/open" element={<OpenRoute />} />
        <Route path="/access" element={<RequestAccessScreen onActivate={() => navigate('/activate')} onCreator={() => navigate('/join')} onBrand={() => navigate('/join/brand')} onLogin={() => navigate('/login')} />} />
        <Route path="/activate" element={<Activate />} />
        <Route path="/activate/:number" element={<Activate />} />
        <Route path="/how-it-works" element={<SitePage page="how" />} />
        <Route path="/download" element={<SitePage page="download" />} />
        <Route path="/about" element={<SitePage page="about" />} />
        <Route path="/contact" element={<SitePage page="contact" />} />
        <Route path="/terms" element={<Legal page="terms" />} />
        <Route path="/privacy" element={<Legal page="privacy" />} />
        <Route path="/join" element={<JoinRoute />} />
        <Route path="/join/brand" element={<JoinRoute />} />
        <Route path="/team/:token" element={<TeamInviteRoute />} />
        <Route path="/password/forgot" element={<ForgotPasswordScreen onBack={() => navigate('/login')} onDone={() => navigate(takeReturn(), { replace: true })} />} />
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
          <Route path="discover/:code?" element={<Role creator={<DiscoverRoute />} brand={<Navigate to="/" replace />} />} />
          <Route path="bookings" element={<Role creator={<BookingsRoute side="influencer" />} brand={<Navigate to="/requests" replace />} />} />
          <Route path="bookings/past" element={<Role creator={<PastRoute side="influencer" />} brand={<Navigate to="/requests/past" replace />} />} />
          <Route path="bookings/:code" element={<Role creator={<BookingRoute />} brand={<OtherSide to="/requests" />} />} />
          <Route path="bookings/:code/pass" element={<PassRoute />} />
          <Route path="inbox" element={<InboxRoute />} />
          <Route path="inbox/:code" element={<ConversationRoute />} />
          <Route path="invitations" element={<Role brand={<InvitationsScreen onOpen={(code) => navigate(`/invitations/${code}`)} onNew={() => navigate('/invitations/new')} onScan={() => navigate('/scan')} />} creator={<Navigate to="/discover" replace />} />} />
          <Route path="invitations/new" element={<Role brand={<BuilderRoute />} creator={<Navigate to="/" replace />} />} />
          <Route path="invitations/:code/edit" element={<Role brand={<EditInvitationRoute />} creator={<OtherSide to="/discover" />} />} />
          <Route path="invitations/:code" element={<Role brand={<HouseInvitationRoute />} creator={<OtherSide to="/discover" />} />} />
          <Route path="requests" element={<Role brand={<BookingsRoute side="brand" />} creator={<Navigate to="/bookings" replace />} />} />
          <Route path="requests/past" element={<Role brand={<PastRoute side="brand" />} creator={<Navigate to="/bookings/past" replace />} />} />
          <Route path="requests/:code" element={<Role brand={<RequestRoute />} creator={<OtherSide to="/bookings" />} />} />
          <Route path="past/:code" element={<PastCollaborationRoute />} />
          <Route path="scan" element={<Role brand={<ScanScreen onBack={() => navigate('/')} onOpenProfile={(code) => navigate(`/${code}`)} />} creator={<Navigate to="/" replace />} />} />
          <Route path="club" element={<Role brand={<ClubRoute />} creator={<Navigate to="/" replace />} />} />
          <Route path="card" element={<Role brand={<Navigate to="/" replace />} creator={<CardScreen onClose={back('/')} onIn={(code) => navigate(`/bookings/${code}`, { replace: true })} />} />} />
          <Route path="house" element={<MeRoute />} />
          <Route path="house/content" element={<Role brand={<ContentRoute />} creator={<Navigate to="/" replace />} />} />
          <Route path="house/locations" element={<Managers><LocationsRoute /></Managers>} />
          <Route path="house/team" element={<Managers><TeamRoute /></Managers>} />
          <Route path="me" element={<MeRoute />} />
          <Route path="me/card" element={<Role brand={<Navigate to="/settings" replace />} creator={<CardSettingsScreen onBack={back('/settings', true)} onOpenCard={() => { void requestTiltPermission(); navigate('/card'); }} />} />} />
          <Route path="me/account" element={<AccountScreen onAbout={() => navigate('/me/about')} onBack={back('/settings', true)} onLeave={() => navigate('/me/leave')} onViewProfile={(u) => navigate(`/${u}`)} />} />
          <Route path="me/about" element={<EditAboutScreen onBack={back('/me/account', true)} />} />
          <Route path="me/leave" element={<LeaveRoute />} />
          <Route path="me/support" element={<SupportRoute />} />
          {/* From before 0.18.0, in emails and bookmarks. */}
          <Route path="me/support/new" element={<Navigate to="/me/support" replace />} />
          <Route path="me/support/:code" element={<SupportThreadRoute />} />
          <Route path="notifications" element={<NotificationsRoute />} />
          <Route path="activity" element={<Navigate to="/notifications" replace />} />
          <Route path="settings" element={<SettingsListRoute />} />
          <Route path="settings/app" element={<SettingsScreen onBack={back('/settings', true)} />} />
          <Route path="settings/privacy" element={<PrivacyRoute />} />
          <Route path="settings/plan" element={<Managers><PlanRoute /></Managers>} />
          {/* Members live at the root: /marex. Static paths above always win. */}
          <Route path=":username" element={<ProfileRoute />} />
        </Route>
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </LinksProvider>
  );
}
