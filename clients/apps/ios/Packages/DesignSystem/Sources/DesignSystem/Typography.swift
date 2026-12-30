import CoreText
import SwiftUI
import UIKit

/// Type on iOS (user decision 2026-12-17): headings in the theme's display face
/// (Plus Jakarta Sans at the theme's display weight: Rawtracks 700 from 20pt up, 500 below), everything else in Apple's system font (SF Pro).
public enum Typography {
    /// Registers the bundled fonts once, before any view draws. Call at app start.
    @MainActor
    public static func registerFonts() {
        guard !registered else { return }
        registered = true
        let urls = Bundle.module.urls(forResourcesWithExtension: "ttf", subdirectory: "Fonts") ?? []
        for url in urls {
            CTFontManagerRegisterFontsForURL(url as CFURL, .process, nil)
        }
    }

    @MainActor private static var registered = false

    /// PostScript names of the bundled faces, by family and weight.
    static func postScriptName(family: String, weight: Int) -> String? {
        guard family == "Plus Jakarta Sans" else { return nil }
        switch weight {
        case ..<350: return "PlusJakartaSans-Light"
        case ..<450: return "PlusJakartaSans-Regular"
        case ..<650: return "PlusJakartaSans-Medium"
        case ..<750: return "PlusJakartaSans-Bold"
        default: return "PlusJakartaSans-ExtraBold"
        }
    }

    /// Large titles have the theme's weight, small ones a lighter one (user decision 2026-12-30).
    static func titleWeight(_ size: CGFloat, tokens: ThemeTokens) -> Int {
        size < 20 ? min(500, tokens.type.displayWeight) : tokens.type.displayWeight
    }

    /// The display face at a size, scaling with Dynamic Type relative to `style`.
    public static func display(_ size: CGFloat, theme: Theme, relativeTo style: Font.TextStyle = .largeTitle) -> Font {
        display(size, cssWeight: titleWeight(size, tokens: theme.tokens), theme: theme, relativeTo: style)
    }

    /// The display face at a given CSS weight (300 light, 400 regular, 500 medium, 700 bold, 800 extra bold: the splash).
    public static func display(_ size: CGFloat, cssWeight: Int, theme: Theme, relativeTo style: Font.TextStyle = .largeTitle) -> Font {
        if let family = theme.tokens.displayFamily,
           let name = postScriptName(family: family, weight: cssWeight) {
            return .custom(name, size: size, relativeTo: style)
        }
        return .system(size: size, weight: weight(cssWeight))
    }

    /// The same face for UIKit (navigation bar titles).
    public static func displayUIFont(_ size: CGFloat, tokens: ThemeTokens) -> UIFont {
        if let family = tokens.displayFamily,
           let name = postScriptName(family: family, weight: titleWeight(size, tokens: tokens)),
           let font = UIFont(name: name, size: size) {
            return UIFontMetrics(forTextStyle: .largeTitle).scaledFont(for: font)
        }
        return .systemFont(ofSize: size, weight: titleWeight(size, tokens: tokens) >= 650 ? .bold : .medium)
    }

    static func weight(_ css: Int) -> Font.Weight {
        switch css {
        case ..<250: return .thin
        case ..<350: return .light
        case ..<450: return .regular
        case ..<550: return .medium
        case ..<650: return .semibold
        case ..<750: return .bold
        default: return .heavy
        }
    }
}

public extension View {
    /// A heading in the display face.
    func displayFont(_ size: CGFloat, relativeTo style: Font.TextStyle = .title) -> some View {
        modifier(DisplayFont(size: size, style: style))
    }

    /// The Rawtracks control label: small, uppercase, tracked (theme decides).
    func controlLabel(size: CGFloat = 12) -> some View {
        modifier(ControlLabel(size: size))
    }
}

private struct DisplayFont: ViewModifier {
    @Environment(\.theme) private var theme
    let size: CGFloat
    let style: Font.TextStyle

    func body(content: Content) -> some View {
        content.font(Typography.display(size, theme: theme, relativeTo: style))
    }
}

private struct ControlLabel: ViewModifier {
    @Environment(\.theme) private var theme
    let size: CGFloat

    func body(content: Content) -> some View {
        let type = theme.tokens.type
        content
            .font(.system(size: size, weight: Typography.weight(type.controlWeight)))
            .tracking(size * type.controlTrackingEm)
            .textCase(type.controlUppercase ? .uppercase : nil)
    }
}

public extension View {
    /// The title in the middle of the bar, drawn by ourselves: on a page with a map
    /// iOS puts its own typeface in the bar's once the map is there.
    func ownTitle(_ title: String) -> some View {
        navigationTitle(title)
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .principal) { BarTitle(title: title) } }
    }
}

private struct BarTitle: View {
    @Environment(\.theme) private var theme
    let title: String

    var body: some View {
        Text(title)
            .displayFont(18, relativeTo: .headline)
            .foregroundStyle(theme.fg)
            .lineLimit(1)
            .accessibilityAddTraits(.isHeader)
    }
}

/// Navigation bar titles in the display face, coloured for light and dark.
public enum NavigationBarStyle {
    @MainActor
    public static func apply() {
        guard let dark = Tokens.themes.first(where: { $0.isDark }),
              let light = Tokens.themes.first(where: { !$0.isDark }) else { return }
        let fg = UIColor { traits in
            traits.userInterfaceStyle == .dark ? dark.colors.fg.uiColor : light.colors.fg.uiColor
        }
        let bar = UINavigationBar.appearance()
        bar.largeTitleTextAttributes = [.font: Typography.displayUIFont(34, tokens: dark), .foregroundColor: fg]
        bar.titleTextAttributes = [.font: Typography.displayUIFont(18, tokens: dark), .foregroundColor: fg]
        // A bar over content that does not scroll (the Discover map) uses its
        // standard appearance, which ignores the attributes above: give it the
        // same fonts on the system's default background. The scroll-edge look
        // is derived from it, so the bars look as before.
        let standard = UINavigationBarAppearance()
        standard.configureWithDefaultBackground()
        standard.largeTitleTextAttributes = bar.largeTitleTextAttributes ?? [:]
        standard.titleTextAttributes = bar.titleTextAttributes ?? [:]
        bar.standardAppearance = standard
        bar.compactAppearance = standard
    }
}
