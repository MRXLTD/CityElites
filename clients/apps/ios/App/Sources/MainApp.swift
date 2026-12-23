import DesignSystem
import SwiftUI

@main
struct MainApp: App {
    @UIApplicationDelegateAdaptor(AppDelegate.self) private var delegate
    @State private var appearance: AppearanceStore
    @State private var session: Session
    @Environment(\.scenePhase) private var scenePhase
    /// Over everything while the session starts, at least a second, then fades.
    @State private var splash = !ProcessInfo.processInfo.arguments.contains { $0.hasPrefix("-screenshot.") }

    init() {
        Typography.registerFonts()
        NavigationBarStyle.apply()
        let appearance = AppearanceStore()
        _appearance = State(initialValue: appearance)
        _session = State(initialValue: Session(appearance: appearance))
    }

    var body: some Scene {
        WindowGroup {
            ZStack {
                Themed(appearance) {
                    SessionGate()
                }
                if splash {
                    SplashView(theme: appearance.theme(for: .dark))
                        .transition(.opacity)
                        .zIndex(1)
                }
            }
            .environment(appearance)
            .environment(session)
            .preferredColorScheme(appearance.preferredScheme)
            .task {
                let start = Date()
                await session.restore()
                let left = 1 - Date().timeIntervalSince(start)
                if left > 0 { try? await Task.sleep(for: .seconds(left)) }
                withAnimation(.easeOut(duration: 0.5)) { splash = false }
            }
            // Email links: sign in (<bundle id>://login/<token>) and activate the card (<bundle id>://activate/<number>).
            .onOpenURL { session.open($0) }
            // The home-screen icon's E follows the accent colour when the
            // member asked for it (App Settings → Apply to app icon).
            .onChange(of: scenePhase) { _, phase in
                if phase == .active { AccentIcon.follow(appearance.accentName) }
            }
        }
    }
}

/// The crown mark (2026-12-19): the crown and the bar under it, each tinted.
struct LogoMark: View {
    let crown: Color
    let bar: Color

    var body: some View {
        ZStack {
            Image("MarkCrown").renderingMode(.template).resizable().scaledToFit().foregroundStyle(crown)
            Image("MarkBar").renderingMode(.template).resizable().scaledToFit().foregroundStyle(bar)
        }
        .aspectRatio(777 / 517, contentMode: .fit)
        .accessibilityHidden(true)
    }
}

/// The launch splash (user decisions 2026-12-19): the crown mark over the name in bold Plus Jakarta
/// Sans, its first word white and the rest in the member's accent (lime by
/// default), on black with a grey glow top right and an accent glow bottom left.
struct SplashView: View {
    let theme: Theme

    var body: some View {
        let name = AppConfig.displayName.uppercased()
        let cut = name.lastIndex(of: " ")
        ZStack {
            Color.black
            RadialGradient(colors: [Color.white.opacity(0.12), .clear], center: UnitPoint(x: 1, y: 0), startRadius: 0, endRadius: 460)
            RadialGradient(colors: [theme.action.opacity(0.22), .clear], center: UnitPoint(x: 0, y: 1), startRadius: 0, endRadius: 420)
            VStack(spacing: 22) {
                LogoMark(crown: theme.accent, bar: .white)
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
            .tracking(-1.7)
            .multilineTextAlignment(.center)
            }
            .padding(24)
        }
        .ignoresSafeArea()
        .environment(\.colorScheme, .dark)
        .accessibilityElement(children: .combine)
        .accessibilityLabel(AppConfig.displayName)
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

    static var showsCard: Bool { UserDefaults.standard.bool(forKey: "screenshot.card") }
    /// `-screenshot.bookings past` opens that list; `-screenshot.booking CSPAM` opens that booking.
    static var bookingsScope: BookingsScreen.Scope {
        BookingsScreen.Scope(rawValue: UserDefaults.standard.string(forKey: "screenshot.bookings") ?? "") ?? .upcoming
    }
    static var openBooking: String? { UserDefaults.standard.string(forKey: "screenshot.booking") }
    static var turnsSideways: Bool { UserDefaults.standard.bool(forKey: "screenshot.landscape") }
    /// Shows the login screen even in a preview build (`-screenshot.login YES`).
    /// `-screenshot.auth join|forgot` opens that signed-out page (with `-screenshot.login YES`).
    static var authRoute: AuthRoute? { AuthRoute(rawValue: UserDefaults.standard.string(forKey: "screenshot.auth") ?? "") }
    /// `-screenshot.invitation ETAST`, `-screenshot.scrolled YES`, `-screenshot.thread CSPAM`.
    static var openInvitation: String? { UserDefaults.standard.string(forKey: "screenshot.invitation") }
    static var discoverScrolled: Bool { UserDefaults.standard.bool(forKey: "screenshot.scrolled") }
    /// `-screenshot.updates YES`: the Inbox on its Updates tab.
    static var showsUpdates: Bool { UserDefaults.standard.bool(forKey: "screenshot.updates") }
    /// The brand journey: `-journey.scan <text>` hands the scanner a picture
    /// of a dark card's code with that text, `-journey.photo YES` stands in for
    /// the photo picker. The simulator has no camera.
    static var scanDrill: String? { UserDefaults.standard.string(forKey: "journey.scan") }
    @MainActor static var samplePhoto: UIImage? {
        guard UserDefaults.standard.bool(forKey: "journey.photo") else { return nil }
        let size = CGSize(width: 1500, height: 1500)
        return UIGraphicsImageRenderer(size: size).image { context in
            for i in 0 ..< 10 {
                UIColor(white: 0.15 + CGFloat(i) * 0.07, alpha: 1).setFill()
                context.fill(CGRect(x: 0, y: CGFloat(i) * 150, width: size.width, height: 150))
            }
        }
    }
    static var openThread: String? { UserDefaults.standard.string(forKey: "screenshot.thread") }
    static var openProfile: String? { UserDefaults.standard.string(forKey: "screenshot.profile") }
    static var showsLogin: Bool { UserDefaults.standard.bool(forKey: "screenshot.login") }
    /// `-screenshot.loginStep code|password` opens that step of the login (screenshots).
    static var loginStep: LoginScreen.Step { LoginScreen.Step(rawValue: UserDefaults.standard.string(forKey: "screenshot.loginStep") ?? "") ?? .email }
    static var opensSettings: Bool { UserDefaults.standard.bool(forKey: "screenshot.settings") }
    /// Opens a page of Me: account, activity, card-settings or profile.
    static var openMePage: String? { UserDefaults.standard.string(forKey: "screenshot.me") }
    /// The preview card's status: member, insider (default), club or city_elite.
    static var sampleStatus: String { UserDefaults.standard.string(forKey: "screenshot.status") ?? "insider" }
}
