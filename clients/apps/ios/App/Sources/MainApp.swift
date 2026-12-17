import DesignSystem
import SwiftUI

@main
struct MainApp: App {
    @State private var appearance = AppearanceStore()

    init() {
        Typography.registerFonts()
        NavigationBarStyle.apply()
    }

    var body: some Scene {
        WindowGroup {
            Themed(appearance) {
                RootView()
            }
            .environment(appearance)
            .preferredColorScheme(appearance.preferredScheme)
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
    static var opensSettings: Bool { UserDefaults.standard.bool(forKey: "screenshot.settings") }
}
