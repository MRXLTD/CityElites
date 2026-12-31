import SwiftUI
import UIKit

// The first shared components, mirroring packages/ui on the web in look,
// not in markup. Every colour, radius and type choice comes from the theme.

/// A content card: surface, hairline border, the theme's large radius. What is in it
/// is boxed, so that a page of many cards stays light on the main thread's stack.
public struct Card<Content: View>: View {
    @Environment(\.theme) private var theme
    private let padding: CGFloat
    private let content: AnyView

    public init(padding: CGFloat = 16, @ViewBuilder content: () -> Content) {
        self.padding = padding
        self.content = content().boxed()
    }

    public var body: some View {
        content
            .padding(padding)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }
}

/// A small status label. Accent = something for you to do; neutral = information.
public struct Pill: View {
    public enum Tone: Sendable { case accent, neutral, positive, negative }

    @Environment(\.theme) private var theme
    private let text: String
    private let tone: Tone

    public init(_ text: String, tone: Tone = .neutral) {
        self.text = text
        self.tone = tone
    }

    public var body: some View {
        Text(text)
            .controlLabel(size: 11)
            .lineLimit(1)
            .padding(.horizontal, 10)
            .padding(.vertical, 5)
            .foregroundStyle(foreground)
            .background(background, in: TokenShape(theme.radius.pill))
    }

    private var foreground: Color {
        switch tone {
        case .accent: return theme.actionFg
        case .neutral: return theme.fg
        case .positive: return theme.positive
        case .negative: return theme.negative
        }
    }

    private var background: Color {
        switch tone {
        case .accent: return theme.action
        case .neutral: return theme.surfaceRaised
        case .positive: return theme.positive.opacity(0.14)
        case .negative: return theme.negative.opacity(0.14)
        }
    }
}

/// The main button: the accent fill with its own text colour, the theme's control shape.
/// `compact`: as wide as its words, 34pt high (a button in a row).
public struct PrimaryButtonStyle: ButtonStyle {
    @Environment(\.theme) private var theme
    @Environment(\.isEnabled) private var isEnabled
    private let compact: Bool

    public init(compact: Bool = false) {
        self.compact = compact
    }

    public func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .controlLabel(size: compact ? 12 : 13)
            .padding(.horizontal, compact ? 14 : 0)
            .frame(maxWidth: compact ? nil : .infinity, minHeight: compact ? 34 : 50)
            .foregroundStyle(theme.actionFg)
            // Not yet usable: solid, a darker shade of the accent, never
            // see-through (user decision 2026-12-18).
            .background {
                TokenShape(theme.radius.control).fill(theme.action)
                    .overlay { if !isEnabled { TokenShape(theme.radius.control).fill(Color.black.opacity(0.55)) } }
            }
            .opacity(configuration.isPressed ? 0.8 : 1)
            // The tap area stays at least 44pt.
            .padding(.vertical, compact ? 5 : 0)
            .contentShape(Rectangle())
    }
}

/// The quiet button: hairline outline, text in the foreground colour.
/// Apple's sizes (user decision 2026-12-19): 50pt, `compact` 34pt.
/// `compact`: as wide as its words plus padding (a button beside
/// other content, e.g. "View booking" in a card).
public struct SecondaryButtonStyle: ButtonStyle {
    @Environment(\.theme) private var theme
    @Environment(\.isEnabled) private var isEnabled
    private let compact: Bool

    public init(compact: Bool = false) {
        self.compact = compact
    }

    public func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .controlLabel(size: compact ? 12 : 13)
            .lineLimit(1)
            .padding(.horizontal, compact ? 14 : 0)
            .frame(maxWidth: compact ? nil : .infinity, minHeight: compact ? 34 : 50)
            .foregroundStyle(isEnabled ? theme.fg : theme.fgMuted)
            .background(configuration.isPressed ? theme.surfaceRaised : Color.clear, in: TokenShape(theme.radius.control))
            .overlay { TokenShape(theme.radius.control).strokeBorder(theme.borderStrong, lineWidth: 1) }
            // The tap area stays at least 44pt.
            .padding(.vertical, compact ? 5 : 0)
            .contentShape(Rectangle())
    }
}

public extension ButtonStyle where Self == PrimaryButtonStyle {
    static var primary: PrimaryButtonStyle { PrimaryButtonStyle() }
    static var primaryCompact: PrimaryButtonStyle { PrimaryButtonStyle(compact: true) }
}

public extension ButtonStyle where Self == SecondaryButtonStyle {
    static var secondary: SecondaryButtonStyle { SecondaryButtonStyle() }
    static var secondaryCompact: SecondaryButtonStyle { SecondaryButtonStyle(compact: true) }
}

/// A section heading in the display face.
public struct SectionTitle: View {
    @Environment(\.theme) private var theme
    private let text: String

    public init(_ text: String) {
        self.text = text
    }

    public var body: some View {
        Text(text)
            .displayFont(22)
            .foregroundStyle(theme.fg)
            .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// City Elite's crown at the corner of a photo: our own lime, whatever accent the member
/// chose (user decision 2026-12-30), a line of the page's colour between it and the photo.
public struct EliteBubble: View {
    @Environment(\.theme) private var theme
    private let width: CGFloat
    private let gap: CGFloat

    public init(width: CGFloat, gap: CGFloat = 2) {
        self.width = width
        self.gap = gap
    }

    public var body: some View {
        LogoMark(crown: .black, bar: .black)
            .frame(width: width * 0.62)
            .frame(width: width, height: width)
            .background(theme.brand, in: Circle())
            .padding(gap)
            .background(theme.bg, in: Circle())
            .offset(x: gap, y: -gap)
            .accessibilityHidden(true)
    }
}

/// A member's photo, always a circle: their initials until it loads or without
/// one. A City Elite member's wears the logo's crown in a bubble at the top
/// right, wherever it appears (user decisions 2026-12-23; no ring: 2026-12-24).
public struct Avatar: View {
    @Environment(\.theme) private var theme
    private let name: String
    private let size: CGFloat
    private let imageURL: URL?
    private let elite: Bool

    public init(name: String, imageURL: URL? = nil, size: CGFloat = 48, elite: Bool = false) {
        self.name = name
        self.imageURL = imageURL
        self.size = size
        self.elite = elite
    }

    public var body: some View {
        photo
            .overlay(alignment: .topTrailing) { if elite { bubble } }
            .accessibilityHidden(true)
    }

    private var bubble: some View { EliteBubble(width: max(15, size * 0.3), gap: max(1.5, (size / 36).rounded())) }

    private var photo: some View {
        ZStack {
            Text(initials)
                .font(.system(size: size * 0.36, weight: .medium))
                .foregroundStyle(theme.fg)
            if let imageURL {
                RemotePhoto(url: imageURL, placeholder: false)
            }
        }
        .frame(width: size, height: size)
        .background(theme.surfaceRaised)
        .clipShape(Circle())
        .overlay { Circle().strokeBorder(theme.border, lineWidth: 1) }
    }

    private var initials: String {
        name.split(separator: " ").prefix(2).compactMap { $0.first.map(String.init) }.joined().uppercased()
    }
}

/// The logo's mark: the crown over its bar, each tinted.
public struct LogoMark: View {
    private let crown: Color
    private let bar: Color

    public init(crown: Color, bar: Color) {
        self.crown = crown
        self.bar = bar
    }

    public var body: some View {
        ZStack {
            Image("MarkCrown", bundle: .module).renderingMode(.template).resizable().scaledToFit().foregroundStyle(crown)
            Image("MarkBar", bundle: .module).renderingMode(.template).resizable().scaledToFit().foregroundStyle(bar)
        }
        .aspectRatio(653 / 436, contentMode: .fit)
        .accessibilityHidden(true)
    }
}

/// A tag over a photo: glass, small caps text in the photo's text colour, or solid
/// in the accent where it should be seen first (`accent`). How a booking stands has
/// a `tone` (user decision 2026-12-26).
public struct PhotoTag: View {
    @Environment(\.theme) private var theme
    private let text: String
    private let systemImage: String?
    private let tone: StatusTone?

    /// Always glass, in the colour of what it says (user decision 2026-12-30).
    public init(_ text: String, systemImage: String? = nil, tone: StatusTone? = nil) {
        self.text = text
        self.systemImage = systemImage
        self.tone = tone
    }

    public var body: some View {
        if let tone {
            label.statusGlass(tone, theme: theme, onPhoto: true)
        } else {
            label
                .foregroundStyle(theme.onPhoto)
                .glassSurface(TokenShape(theme.radius.pill), tint: Color.black.opacity(0.4))
                .darkOnPhoto(true)
        }
    }

    private var label: some View {
        HStack(spacing: 5) {
            if let systemImage { Image(systemName: systemImage).font(.system(size: 10, weight: .bold)) }
            Text(text).controlLabel(size: 11).lineLimit(1).minimumScaleFactor(0.75)
        }
        .padding(.horizontal, 10)
        .padding(.vertical, 6)
    }
}

/// How something stands (a booking, an invitation) on the page itself: the same
/// glass as the tag on its photo.
public struct StatusPill: View {
    @Environment(\.theme) private var theme
    private let text: String
    /// City Elite's own: the crown, both in our own lime.
    private let elite: Bool
    private let tone: StatusTone?
    /// A brand's rating, "4.9/5": the verified ribbon stands after it, never a star before it (user decision 2026-12-30).
    private let rated: Bool

    public init(_ text: String, elite: Bool = false, tone: StatusTone? = nil, rated: Bool = false) {
        self.text = text
        self.elite = elite
        self.tone = tone
        self.rated = rated
    }

    public var body: some View {
        if let tone {
            label.statusGlass(tone, theme: theme, onPhoto: false)
        } else {
            label
                .foregroundStyle(elite ? theme.eliteInk : theme.fg)
                .glassSurface(TokenShape(theme.radius.pill))
        }
    }

    private var label: some View {
        HStack(spacing: 6) {
            if elite { LogoMark(crown: theme.brand, bar: theme.brand).frame(height: 11) }
            Text(text).controlLabel(size: 11).lineLimit(1)
            if rated { Image(systemName: "checkmark.seal.fill").font(.system(size: 11)).foregroundStyle(theme.action).accessibilityHidden(true) }
        }
        .padding(.horizontal, 10)
        .padding(.vertical, 6)
    }
}

/// One photo from a URL, filling its frame. Shown at once when it is already
/// in memory (PhotoCache), with a placeholder only while it first loads.
public struct RemotePhoto: View {
    private let url: URL
    private let seed: Int
    /// Without one whatever lies behind shows until the photo is there (a face's initials).
    private let placeholder: Bool
    @State private var image: UIImage?

    public init(url: URL, seed: Int = 0, placeholder: Bool = true) {
        self.url = url
        self.seed = seed
        self.placeholder = placeholder
    }

    public var body: some View {
        let shown = image ?? PhotoCache.shared.cached(url)
        Color.clear
            .overlay {
                if let shown {
                    Image(uiImage: shown).resizable().scaledToFill().transition(.opacity)
                        // What hangs over the edges is cut off for the eye only: it would still take the taps there.
                        .allowsHitTesting(false)
                } else if placeholder {
                    PhotoPlaceholder(seed: seed)
                }
            }
            .animation(.easeOut(duration: 0.2), value: shown != nil)
            .clipped()
            .contentShape(Rectangle())
            .accessibilityHidden(true)
            .task(id: url) {
                // Another photo in the same place: a new one of oneself.
                image = PhotoCache.shared.cached(url)
                if image == nil { image = await PhotoCache.shared.load(url) }
            }
    }
}

/// Greyscale stand-in for a photo (site photos are greyscale; user decision).
public struct PhotoPlaceholder: View {
    private let seed: Int

    public init(seed: Int) {
        self.seed = seed
    }

    public var body: some View {
        let shades: [Double] = [0.18, 0.28, 0.12, 0.34, 0.22]
        let a = shades[seed % shades.count]
        let b = shades[(seed + 2) % shades.count]
        LinearGradient(colors: [Color(white: a), Color(white: b * 0.5)], startPoint: .topLeading, endPoint: .bottomTrailing)
            .overlay {
                Image(systemName: "photo")
                    .font(.system(size: 28, weight: .light))
                    .foregroundStyle(.white.opacity(0.25))
            }
    }
}

/// How many are new or wait: white digits in a red bubble, the same everywhere
/// (user decisions 2026-12-26 and 30). Nothing for none.
public struct RedCount: View {
    @Environment(\.theme) private var theme
    private let count: Int
    private let label: String?

    /// `label` says it in words, where nothing else does.
    public init(_ count: Int, label: String? = nil) {
        self.count = count
        self.label = label
    }

    public var body: some View {
        if count > 0 {
            Text(count > 99 ? "99+" : "\(count)")
                .font(.system(size: 12, weight: .semibold))
                .monospacedDigit()
                .foregroundStyle(theme.onPhoto)
                .padding(.horizontal, 5)
                .frame(minWidth: 20, minHeight: 20)
                .background(theme.badge, in: Capsule())
                .accessibilityLabel(label ?? "")
                .accessibilityHidden(label == nil)
        }
    }
}

/// A round glass button (circles use the `round` radius in every theme).
/// `accent`: a page's own button in its header, its icon in the accent.
/// `count`: how many are new, in a red bubble at its edge.
public struct GlassIconButton: View {
    @Environment(\.theme) private var theme
    private let systemImage: String
    private let label: String
    private let accent: Bool
    private let count: Int
    private let action: () -> Void

    public init(_ label: String, systemImage: String, accent: Bool = false, count: Int = 0, action: @escaping () -> Void) {
        self.label = label
        self.systemImage = systemImage
        self.accent = accent
        self.count = count
        self.action = action
    }

    public var body: some View {
        Button(action: action) {
            Image(systemName: systemImage)
                .font(.system(size: 18, weight: .medium))
                .foregroundStyle(accent ? theme.accent : theme.fg)
                .frame(width: 48, height: 48)
                .glassSurface(Circle(), interactive: true)
                // All of the circle takes the tap: glass alone leaves it to the symbol.
                .contentShape(Circle())
                .overlay(alignment: .topTrailing) { RedCount(count).offset(x: 3, y: -3) }
        }
        .buttonStyle(.plain)
        .accessibilityLabel(label)
    }
}

/// A finish's glow from the bottom right corner (Black's lime), as the web
/// draws it: transparent at 60% of the card's diagonal. Nothing for finishes
/// without one.
public struct CardFinishGlow: View {
    private let finish: CardFinishTokens

    public init(_ finish: CardFinishTokens) {
        self.finish = finish
    }

    public var body: some View {
        if let glow = finish.glow {
            GeometryReader { geo in
                let diagonal = (geo.size.width * geo.size.width + geo.size.height * geo.size.height).squareRoot()
                RadialGradient(colors: [glow.color, glow.color.opacity(0)], center: .bottomTrailing, startRadius: 0, endRadius: diagonal * 0.6)
            }
            .allowsHitTesting(false)
            .accessibilityHidden(true)
        }
    }
}

/// A menu's row with its symbol in the text's colour (user decision 2026-12-30),
/// not in the accent as a menu would have it.
public struct MenuLabel: View {
    private let title: String
    private let systemImage: String

    public init(_ title: String, systemImage: String) {
        self.title = title
        self.systemImage = systemImage
    }

    public var body: some View {
        Label {
            Text(title)
        } icon: {
            if let plain = UIImage(systemName: systemImage)?.withTintColor(.label, renderingMode: .alwaysOriginal) {
                Image(uiImage: plain)
            }
        }
    }
}

/// A line at the end of a page that leads away from it (Log out, Leave, Report):
/// small, in the middle, without an arrow (user decision 2026-12-30). A button's label.
public struct QuietLabel: View {
    @Environment(\.theme) private var theme
    private let title: String

    public init(_ title: String) {
        self.title = title
    }

    public var body: some View {
        Text(title)
        .font(.footnote)
        .foregroundStyle(theme.fgMuted)
        .frame(maxWidth: .infinity, minHeight: 44)
        .contentShape(Rectangle())
    }
}

/// A menu's row that takes something away: its symbol is as red as its words
/// (user decision 2026-12-26). A menu tints every symbol with the accent, unless
/// the picture brings its own colour.
public struct DestructiveLabel: View {
    private let title: String
    private let systemImage: String

    public init(_ title: String, systemImage: String) {
        self.title = title
        self.systemImage = systemImage
    }

    public var body: some View {
        Label {
            Text(title)
        } icon: {
            if let red = UIImage(systemName: systemImage)?.withTintColor(.systemRed, renderingMode: .alwaysOriginal) {
                Image(uiImage: red)
            }
        }
    }
}
