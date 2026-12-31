import DesignSystem
import SwiftUI

@main
struct MainApp: App {
    @UIApplicationDelegateAdaptor(AppDelegate.self) private var delegate
    @State private var appearance: AppearanceStore
    @State private var session: Session
    @Environment(\.scenePhase) private var scenePhase
    /// Over everything while the session starts, at least a second, then fades.
    @State private var splash = LaunchOptions.holdsSplash || !ProcessInfo.processInfo.arguments.contains { $0.hasPrefix("-screenshot.") }

    init() {
        Typography.registerFonts()
        Words.shared.call(AppConfig.displayName)
        // Room for the photos of the pages that can be read without internet.
        URLCache.shared = URLCache(memoryCapacity: 32 * 1024 * 1024, diskCapacity: 300 * 1024 * 1024)
        LastAnswers.tidy()
        Film.shared.prepare()
        NavigationBarStyle.apply()
        CardLight.fixed = LaunchOptions.cardLight
        let appearance = AppearanceStore()
        _appearance = State(initialValue: appearance)
        _session = State(initialValue: Session(appearance: appearance))
    }

    private var asksToSwitch: Binding<Bool> {
        Binding(get: { session.activation != nil && session.me != nil && !session.isWorking }, set: { _ in })
    }

    var body: some Scene {
        WindowGroup {
            ZStack {
                Themed(appearance) {
                    SessionGate()
                        .saysWhenOffline()
                }
                // Every web link, on every page and in every sheet.
                .environment(\.openURL, OpenURLAction { WebDrawer.open($0, appearance) })
                if splash {
                    SplashView(theme: appearance.theme(for: .dark))
                        .transition(.opacity)
                        .zIndex(1)
                }
            }
            .environment(appearance)
            .environment(session)
            .preferredColorScheme(session.isInLoginLook ? .dark : appearance.preferredScheme)
            .task {
                let start = Date()
                await session.restore()
                let left = 1 - Date().timeIntervalSince(start)
                if left > 0 { try? await Task.sleep(for: .seconds(left)) }
                guard !LaunchOptions.holdsSplash else { return }
                withAnimation(.easeOut(duration: 0.5)) { splash = false }
            }
            .task { if let link = LaunchOptions.openLink { _ = WebDrawer.open(link, appearance) } }
            // Email links: sign in (<bundle id>://login/<token>) and activate the card (<bundle id>://activate/<number>).
            .onOpenURL { session.open($0) }
            // Somebody is logged in here already.
            .alert(tr("Activate another card?"), isPresented: asksToSwitch) {
                Button(tr("Log out and activate")) { Task { await session.logOut() } }
                Button(tr("Cancel"), role: .cancel) { session.activation = nil }
            } message: {
                Text(tr("You’re logged in as \(session.me?.displayName ?? ""). To activate the card from your email, you have to log out first."))
            }
            // The home-screen icon's crown follows the accent colour when the
            // member asked for it (App Settings → Apply to app icon).
            .onChange(of: scenePhase) { _, phase in
                guard phase == .active else { return }
                // Logging out and in again leaves the icon alone.
                if session.me != nil { AccentIcon.follow(appearance.accentName) }
                Film.shared.play()
                Languages.refresh(session.api)
            }
            .onChange(of: session.state == .signedOut, initial: true) { _, out in appearance.showsOurs = out }
        }
    }
}

/// The launch splash (user decisions 2026-12-19): the crown mark over the name in bold Plus Jakarta
/// Sans, its first word white and the rest in the member's accent (lime by
/// default), on black with a grey glow top right and an accent glow bottom left.
struct SplashView: View {
    let theme: Theme
    /// iOS's own launch screen has the crown alone, in our lime (`LaunchMark`), in this very place:
    /// from there the name and the member's accent fade in (user decision 2026-12-31).
    @State private var isHere = LaunchOptions.holdsSplash

    var body: some View {
        let name = AppConfig.displayName.uppercased()
        let cut = name.lastIndex(of: " ")
        ZStack {
            Color.black
            RadialGradient(colors: [Color.white.opacity(0.12), .clear], center: UnitPoint(x: 1, y: 0), startRadius: 0, endRadius: 460)
            RadialGradient(colors: [theme.action.opacity(0.06), .clear], center: UnitPoint(x: 0, y: 1), startRadius: 0, endRadius: 420)
            VStack(spacing: 22) {
                LogoMark(crown: isHere ? theme.action : theme.brand, bar: .white)
                    .frame(height: 64)
            Group {
                if let cut {
                    Text(name[..<cut]).foregroundStyle(Color.white) + Text(name[cut...]).foregroundStyle(theme.accent)
                } else {
                    Text(name).foregroundStyle(Color.white)
                }
            }
            .font(Typography.display(34, cssWeight: 800, theme: theme))
            // One step above bold: iOS draws the same face lighter than the site's wordmark; as tight (user decision 2026-12-19).
            .tracking(-0.7)
            .multilineTextAlignment(.center)
            // The room LaunchMark leaves for it.
            .frame(minHeight: 43)
            .opacity(isHere ? 1 : 0)
            }
            .padding(24)
        }
        .ignoresSafeArea()
        .environment(\.colorScheme, .dark)
        .accessibilityElement(children: .combine)
        .accessibilityLabel(AppConfig.displayName)
        .onAppear { withAnimation(.easeOut(duration: 0.3)) { isHere = true } }
    }
}

/// What the build was given: the name (APP_NAME) and the server (API_BASE_URL),
/// both from the GitHub repository variables, never written in code.
enum AppConfig {
    static var displayName: String {
        (Bundle.main.object(forInfoDictionaryKey: "CFBundleDisplayName") as? String) ?? "App"
    }

    static var apiBaseURL: URL? {
        guard let value = Bundle.main.object(forInfoDictionaryKey: "APIBaseURL") as? String,
              !value.trimmingCharacters(in: .whitespaces).isEmpty else { return nil }
        return URL(string: value)
    }

    /// What our emails' links to this app begin with, as it stands in Info.plist.
    static let urlSchemes: [String] = {
        let types = Bundle.main.object(forInfoDictionaryKey: "CFBundleURLTypes") as? [[String: Any]] ?? []
        return types.flatMap { ($0["CFBundleURLSchemes"] as? [String]) ?? [] }.map { $0.lowercased() }
    }()

    static var urlScheme: String? { urlSchemes.first ?? Bundle.main.bundleIdentifier }

    /// A member's public page on the website: what Share sends.
    static func profileLink(_ username: String) -> URL {
        (apiBaseURL ?? URL(string: "https://example.com")!).appending(path: username)
    }

    /// A page of the website.
    static func page(_ path: String) -> URL? { apiBaseURL?.appending(path: path) }

    static var version: String {
        let short = (Bundle.main.object(forInfoDictionaryKey: "CFBundleShortVersionString") as? String) ?? "?"
        let build = (Bundle.main.object(forInfoDictionaryKey: "CFBundleVersion") as? String) ?? "?"
        return "\(short) (\(build))"
    }
}

/// Launch arguments the screenshot script passes, e.g. `-screenshot.tab me`.
/// Launch arguments land in UserDefaults, so `-appearance.mode light` also works.
enum LaunchOptions {
    static var tab: AppTab {
        AppTab(rawValue: UserDefaults.standard.string(forKey: "screenshot.tab") ?? "") ?? .home
    }

    /// `-screenshot.splash YES`: the splash stays, for its picture.
    static var holdsSplash: Bool { UserDefaults.standard.bool(forKey: "screenshot.splash") }
    /// `-screenshot.link https://…`: that page in the drawer for web links.
    static var openLink: URL? { UserDefaults.standard.string(forKey: "screenshot.link").flatMap(URL.init(string:)) }
    static var showsCard: Bool { UserDefaults.standard.bool(forKey: "screenshot.card") }
    /// `-screenshot.bookings past` opens that list; `-screenshot.booking CSPAM` opens that booking.
    static var bookingsScope: BookingsScreen.Scope? {
        BookingsScreen.Scope(rawValue: UserDefaults.standard.string(forKey: "screenshot.bookings") ?? "")
    }
    static var openBooking: String? { UserDefaults.standard.string(forKey: "screenshot.booking") }
    static var turnsSideways: Bool { UserDefaults.standard.bool(forKey: "screenshot.landscape") }
    /// Shows the login screen even in a preview build (`-screenshot.login YES`).
    /// `-screenshot.auth join|forgot` opens that signed-out page (with `-screenshot.login YES`).
    static var authRoute: AuthRoute? { AuthRoute(rawValue: UserDefaults.standard.string(forKey: "screenshot.auth") ?? "") }
    /// `-screenshot.invitation ETAST`, `-screenshot.thread CSPAM`.
    static var openInvitation: String? { UserDefaults.standard.string(forKey: "screenshot.invitation") }
    /// `-screenshot.scrolled 180`: the open page, moved up by that much (what passes behind a header).
    @MainActor static func scrollPage() async {
        let points = UserDefaults.standard.double(forKey: "screenshot.scrolled")
        guard points > 0 else { return }
        try? await Task.sleep(for: .milliseconds(slidesIn ? 2600 : 1500))
        let scene = UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }.first
        guard let window = scene?.keyWindow else { return }
        var view = window.hitTest(CGPoint(x: window.bounds.midX, y: window.bounds.height * 0.6), with: nil)
        while let current = view {
            if let page = current as? UIScrollView,
               slidesIn || page.contentSize.height + page.adjustedContentInset.top + page.adjustedContentInset.bottom > page.bounds.height {
                page.setContentOffset(CGPoint(x: 0, y: page.contentOffset.y + points), animated: true)
                return
            }
            view = current.superview
        }
    }
    /// `-screenshot.slidesIn YES`: a page of Me is opened from Me, as a tap does, instead of being
    /// there from the start: a header made during that slide can differ. A short page moves up too.
    /// App settings with more than one language to choose from.
    static var languages: Bool { UserDefaults.standard.bool(forKey: "screenshot.languages") }
    static var slidesIn: Bool { UserDefaults.standard.bool(forKey: "screenshot.slidesIn") }
    /// `-screenshot.loading creator|brand|start`: nothing is ever answered, so a page shows its placeholders.
    static var loading: String? { UserDefaults.standard.string(forKey: "screenshot.loading") }
    /// `-screenshot.notifications YES`: what the bell on Home opens.
    static var showsNotifications: Bool { UserDefaults.standard.bool(forKey: "screenshot.notifications") }
    /// The journeys: `-journey.scan <text>` hands the scanner a picture of a
    /// dark card's code with that text, `-journey.photo <file>` stands in for the
    /// photo picker (stripes without that file). The simulator has no camera.
    /// `-journey.calm YES`: a UI test taps through. Without it iOS lays its suggested password over the fields.
    static var isJourney: Bool { UserDefaults.standard.bool(forKey: "journey.calm") }
    static var scanDrill: String? { UserDefaults.standard.string(forKey: "journey.scan") }
    @MainActor static var samplePhoto: UIImage? {
        guard let file = UserDefaults.standard.string(forKey: "journey.photo") else { return nil }
        if let photo = UIImage(contentsOfFile: file) { return photo }
        let size = CGSize(width: 1500, height: 1500)
        return UIGraphicsImageRenderer(size: size).image { context in
            for i in 0 ..< 10 {
                UIColor(white: 0.15 + CGFloat(i) * 0.07, alpha: 1).setFill()
                context.fill(CGRect(x: 0, y: CGFloat(i) * 150, width: size.width, height: 150))
            }
        }
    }
    /// `-screenshot.photo file:///…`: the sample member's own photo.
    static var profilePhoto: String? { UserDefaults.standard.string(forKey: "screenshot.photo") }
    /// `-screenshot.work YES`: a profile on its Collaborations tab.
    static var showsWork: Bool { UserDefaults.standard.bool(forKey: "screenshot.work") }
    /// `-screenshot.show saved`: Discover on that choice.
    static var discoverShow: String { UserDefaults.standard.string(forKey: "screenshot.show") ?? "" }
    /// `-screenshot.grid YES`: Discover with two tall cards in a row.
    static var showsGrid: Bool { UserDefaults.standard.bool(forKey: "screenshot.grid") }
    static var openThread: String? { UserDefaults.standard.string(forKey: "screenshot.thread") }
    static var openProfile: String? { UserDefaults.standard.string(forKey: "screenshot.profile") }
    static var showsLogin: Bool { UserDefaults.standard.bool(forKey: "screenshot.login") }
    /// `-screenshot.loginStep code|password` opens that step of the login (screenshots).
    static var loginStep: LoginScreen.Step { LoginScreen.Step(rawValue: UserDefaults.standard.string(forKey: "screenshot.loginStep") ?? "") ?? .email }
    /// `-screenshot.door suspended|declined|welcome|setup|welcomeBack`: what stands between the login
    /// and the app (`cards`: all ten finishes at once);
    /// `-screenshot.doorStep`: write or sent of the first two, any step of the setup (`logo`: a brand's photo).
    static var door: String? { UserDefaults.standard.string(forKey: "screenshot.door") }
    static var doorStep: String { UserDefaults.standard.string(forKey: "screenshot.doorStep") ?? "" }
    static var helpStep: HelpStep { HelpStep(rawValue: doorStep) ?? .page }
    static var opensSettings: Bool { UserDefaults.standard.bool(forKey: "screenshot.settings") }
    /// Opens a page of Me: account, card-settings, privacy, password, terms, support, leave, server or profile.
    static var openMePage: String? { UserDefaults.standard.string(forKey: "screenshot.me") }
    /// The preview card's status: member, insider (default), club or city_elite.
    static var sampleStatus: String { UserDefaults.standard.string(forKey: "screenshot.status") ?? "insider" }
    /// Its finish and shimmer (`-screenshot.finish gold -screenshot.shimmer glitter`).
    static var sampleFinish: String? { UserDefaults.standard.string(forKey: "screenshot.finish") }
    static var sampleShimmer: String? { UserDefaults.standard.string(forKey: "screenshot.shimmer") }
    /// `-screenshot.light 0.36`: the light on a card stands still there, so pictures can be compared.
    static var cardLight: Double? {
        UserDefaults.standard.object(forKey: "screenshot.light") == nil ? nil : UserDefaults.standard.double(forKey: "screenshot.light")
    }
}
