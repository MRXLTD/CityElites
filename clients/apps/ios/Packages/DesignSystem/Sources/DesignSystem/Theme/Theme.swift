import SwiftUI

/// A theme with the member's accent applied, as the web's ThemeProvider does:
/// the accent replaces action, actionFg, accent, focus and accentSoft.
/// Read colours as `theme.bg`, `theme.fgMuted`, `theme.action` and so on.
///
/// Every view reads it, and every copy of a value lies on the main thread's stack
/// (1 MB on a phone): what it holds is a few kilobytes, so it is kept once in
/// `Store` and a theme is only the reference to it.
@dynamicMemberLookup
public struct Theme: Sendable, Hashable {
    private final class Store: Sendable {
        let tokens: ThemeTokens
        let accent: AccentTokens
        let colors: ThemeColors

        init(tokens: ThemeTokens, accent: AccentTokens, colors: ThemeColors) {
            self.tokens = tokens
            self.accent = accent
            self.colors = colors
        }
    }

    private let store: Store

    public var tokens: ThemeTokens { store.tokens }
    public var accentTokens: AccentTokens { store.accent }
    public var colors: ThemeColors { store.colors }

    public init(tokens: ThemeTokens, accent: AccentTokens) {
        let scheme = tokens.isDark ? accent.dark : accent.light
        var c = tokens.colors
        c.action = scheme.fill
        c.actionFg = scheme.onFill
        c.accent = scheme.text
        c.focus = scheme.text
        c.accentSoft = scheme.soft
        store = Store(tokens: tokens, accent: accent, colors: c)
    }

    /// The colours come from the tokens and the accent, so these two decide.
    public static func == (a: Theme, b: Theme) -> Bool {
        a.store === b.store || (a.store.tokens == b.store.tokens && a.store.accent == b.store.accent)
    }

    public func hash(into hasher: inout Hasher) {
        hasher.combine(store.tokens)
        hasher.combine(store.accent)
    }

    public subscript(dynamicMember keyPath: KeyPath<ThemeColors, RGBA>) -> Color {
        store.colors[keyPath: keyPath].color
    }

    public var isDark: Bool { store.tokens.isDark }
    public var radius: ThemeRadii { store.tokens.radius }
    public var motion: ThemeMotion { store.tokens.motion }
    public var memberCard: LinearGradient { store.tokens.memberCard.gradient }

    /// Under the open part of a slider of tabs: dark, for words in the accent; in light
    /// mode a breath of the accent, as lime words are black there.
    public var thumb: Color { isDark ? store.colors.bg.color : store.colors.action.color.opacity(0.35) }

    /// The words "City Elite": our own lime whatever accent the member chose, black on white (user decision 2026-12-30).
    public var eliteInk: Color { isDark ? store.colors.brand.color : store.colors.fg.color }

    /// Good news and plain notices: our own lime too, as in pink or red they read as errors
    /// (user decision 2026-12-30).
    public var noticeInk: Color { eliteInk }
    public var noticeSoft: Color { store.colors.brand.color.opacity(isDark ? 0.14 : 0.42) }

    /// A shadow colour, following the accent where the token says so.
    public func color(_ ref: ColorRef) -> Color {
        switch ref {
        case .fixed(let rgba): return rgba.color
        case .action(let opacity): return store.colors.action.color.opacity(opacity)
        }
    }

    public static let `default` = Theme(tokens: Tokens.themes[0], accent: Tokens.accents[0])

    /// The same accent on the dark theme: for screens that always sit on a
    /// dark photo (the login), whatever the appearance setting.
    public var dark: Theme {
        isDark ? self : Theme(tokens: Tokens.themes.first(where: \.isDark) ?? tokens, accent: accentTokens)
    }
}

private struct ThemeKey: EnvironmentKey {
    static let defaultValue: Theme = .default
}

public extension EnvironmentValues {
    var theme: Theme {
        get { self[ThemeKey.self] }
        set { self[ThemeKey.self] = newValue }
    }
}

public extension View {
    /// Applies a token shadow. SwiftUI shadows have no spread, so a negative
    /// spread shrinks the blur instead, which keeps the soft look of the web.
    func shadow(_ token: ShadowToken, theme: Theme) -> some View {
        shadow(color: theme.color(token.color), radius: max(0, (token.blur + min(0, token.spread)) / 2), x: token.x, y: token.y)
    }
}

/// A rounded rectangle for a token radius; 9999 (fully round) becomes a capsule.
public struct TokenShape: InsettableShape {
    public let radius: Double
    private var inset: CGFloat = 0

    public init(_ radius: Double) {
        self.radius = radius
    }

    public func path(in rect: CGRect) -> Path {
        let r = rect.insetBy(dx: inset, dy: inset)
        let corner = min(CGFloat(radius), min(r.width, r.height) / 2)
        return RoundedRectangle(cornerRadius: corner, style: .continuous).path(in: r)
    }

    public func inset(by amount: CGFloat) -> TokenShape {
        var copy = self
        copy.inset += amount
        return copy
    }
}
