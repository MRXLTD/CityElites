import DesignSystem
import UIKit

/// The home-screen icon can follow the accent colour, only when the member
/// ticks "Apply to app icon" under the colours (user decision 2026-12-18: each
/// change shows iOS's note, too many while browsing colours). Kept on this
/// device (`AccentIcon.key`); untick = the main icon again.
/// The E and the glow take the accent.
/// the E and the glow take the accent. One alternate icon per accent,
/// `AppIcon-<accent>` (made by `scripts/accent-icons.php`, all listed in
/// project.yml); lime is the main icon. iOS shows its own short note each time
/// the icon changes ("You have changed the icon for…"); no public API hides it.
@MainActor
enum AccentIcon {
    static let key = "appIconFollowsAccent"

    static var isOn: Bool { UserDefaults.standard.bool(forKey: key) }

    static func follow(_ accent: String) {
        set(isOn ? accent : Tokens.accents[0].name)
    }

    private static func set(_ accent: String) {
        let app = UIApplication.shared
        // Only while in front (iOS refuses otherwise), never during the CI
        // screenshots (their launch flags would show iOS's note in every shot).
        guard app.supportsAlternateIcons, app.applicationState == .active, !launchedForScreenshots else { return }
        guard Tokens.accents.contains(where: { $0.name == accent }) else { return }
        let wanted: String? = accent == Tokens.accents[0].name ? nil : "AppIcon-\(accent)"
        guard app.alternateIconName != wanted else { return }
        // The async form: the completion form may call back off the main thread,
        // which Swift 6 stops the app for.
        Task { try? await app.setAlternateIconName(wanted) }
    }

    private static var launchedForScreenshots: Bool {
        ProcessInfo.processInfo.arguments.contains { $0.hasPrefix("-screenshot.") || $0.hasPrefix("-appearance.") }
    }
}
