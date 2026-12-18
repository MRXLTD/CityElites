import DesignSystem
import SwiftUI

@main
struct MainApp: App {
    @UIApplicationDelegateAdaptor(AppDelegate.self) private var delegate
    @State private var appearance: AppearanceStore
    @State private var session: Session
    @Environment(\.scenePhase) private var scenePhase

    init() {
        Typography.registerFonts()
        NavigationBarStyle.apply()
        let appearance = AppearanceStore()
        _appearance = State(initialValue: appearance)
        _session = State(initialValue: Session(appearance: appearance))
    }

    var body: some Scene {
        WindowGroup {
            Themed(appearance) {
                SessionGate()
            }
            .environment(appearance)
            .environment(session)
            .preferredColorScheme(appearance.preferredScheme)
            .task { await session.restore() }
            // Email links: sign in (<bundle id>://login/<token>) and activate the card (<bundle id>://activate/<number>).
            .onOpenURL { session.open($0) }
            // The home-screen icon's E follows the accent colour.
            .onChange(of: appearance.accentName, initial: true) { _, accent in AccentIcon.follow(accent) }
            .onChange(of: scenePhase) { _, phase in
                if phase == .active { AccentIcon.follow(appearance.accentName) }
            }
        }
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
