import Observation
import SwiftUI

/// Auto follows the phone's setting; the web's App Settings → Appearance.
public enum AppearanceMode: String, CaseIterable, Identifiable, Sendable {
    case auto, light, dark

    public var id: String { rawValue }

    public var label: String {
        switch self {
        case .auto: return tr("Auto")
        case .light: return tr("Light")
        case .dark: return tr("Dark")
        }
    }
}

/// The member's appearance (mode + accent), kept on the device for now.
/// Later it is saved to the account (PATCH /api/v1/me/preferences), as on the web.
@MainActor
@Observable
public final class AppearanceStore {
    // Stored (and observed) values; the public properties below save on change.
    private var storedMode: AppearanceMode
    private var storedAccent: String

    public var mode: AppearanceMode {
        get { storedMode }
        set {
            storedMode = newValue
            defaults.set(newValue.rawValue, forKey: Self.modeKey)
        }
    }

    public var accentName: String {
        get { storedAccent }
        set {
            storedAccent = newValue
            defaults.set(newValue, forKey: Self.accentKey)
        }
    }

    /// Nobody is signed in: our own lime on every page, while the member's choice (and the icon) stay as they are (user decision 2026-12-30).
    public var showsOurs = false

    @ObservationIgnored private let defaults: UserDefaults
    private static let modeKey = "appearance.mode"
    private static let accentKey = "appearance.accent"

    /// Defaults dark + lime, as on the web.
    public init(defaults: UserDefaults = .standard) {
        self.defaults = defaults
        storedMode = AppearanceMode(rawValue: defaults.string(forKey: Self.modeKey) ?? "") ?? .dark
        storedAccent = defaults.string(forKey: Self.accentKey) ?? Tokens.accents[0].name
    }

    public var accent: AccentTokens {
        showsOurs ? Tokens.accents[0] : Tokens.accents.first { $0.name == accentName } ?? Tokens.accents[0]
    }

    /// For `.preferredColorScheme`: nil lets the phone decide.
    public var preferredScheme: ColorScheme? {
        switch mode {
        case .auto: return nil
        case .light: return .light
        case .dark: return .dark
        }
    }

    public func theme(for scheme: ColorScheme) -> Theme {
        let tokens = Tokens.themes.first { $0.isDark == (scheme == .dark) } ?? Tokens.themes[0]
        return Theme(tokens: tokens, accent: accent)
    }
}

/// Puts the right theme (dark or light, with the accent) into the environment.
/// Use inside `.preferredColorScheme(store.preferredScheme)` so the scheme it reads is final.
public struct Themed<Content: View>: View {
    @Environment(\.colorScheme) private var scheme
    private let store: AppearanceStore
    private let content: Content

    public init(_ store: AppearanceStore, @ViewBuilder content: () -> Content) {
        self.store = store
        self.content = content()
    }

    public var body: some View {
        let theme = store.theme(for: scheme)
        content
            .environment(\.theme, theme)
            .tint(theme.accent)
            // Another colour fades in (user decision 2026-12-30).
            .animation(.easeInOut(duration: 0.45), value: store.accent.name)
    }
}
