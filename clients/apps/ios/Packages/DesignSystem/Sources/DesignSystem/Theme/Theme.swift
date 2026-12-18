import SwiftUI

/// A theme with the member's accent applied, as the web's ThemeProvider does:
/// the accent replaces action, actionFg, accent, focus and accentSoft.
/// Read colours as `theme.bg`, `theme.fgMuted`, `theme.action` and so on.
@dynamicMemberLookup
public struct Theme: Sendable, Hashable {
    public let tokens: ThemeTokens
    public let accentTokens: AccentTokens
    public let colors: ThemeColors

    public init(tokens: ThemeTokens, accent: AccentTokens) {
        self.tokens = tokens
        self.accentTokens = accent
        let scheme = tokens.isDark ? accent.dark : accent.light
        var c = tokens.colors
        c.action = scheme.fill
        c.actionFg = scheme.onFill
        c.accent = scheme.text
        c.focus = scheme.text
        c.accentSoft = scheme.soft
        self.colors = c
    }

    public subscript(dynamicMember keyPath: KeyPath<ThemeColors, RGBA>) -> Color {
        colors[keyPath: keyPath].color
    }

    public var isDark: Bool { tokens.isDark }
    public var radius: ThemeRadii { tokens.radius }
    public var motion: ThemeMotion { tokens.motion }
    public var memberCard: LinearGradient { tokens.memberCard.gradient }

    /// A shadow colour, following the accent where the token says so.
    public func color(_ ref: ColorRef) -> Color {
        switch ref {
        case .fixed(let rgba): return rgba.color
        case .action(let opacity): return colors.action.color.opacity(opacity)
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
