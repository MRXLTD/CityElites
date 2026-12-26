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

    private var bubble: some View {
        let width = max(15, size * 0.3)
        // A line of the page's colour keeps it apart from the photo.
        let gap = max(1.5, (size / 36).rounded())
        return LogoMark(crown: theme.bg, bar: theme.bg)
            .frame(width: width * 0.62)
            .frame(width: width, height: width)
            .background(theme.accent, in: Circle())
            .padding(gap)
            .background(theme.bg, in: Circle())
            .offset(x: gap, y: -gap)
    }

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

/// A tag over a photo: glass, small caps text in the photo's text colour. How a
/// booking stands has a `tone` (user decision 2026-12-26).
public struct PhotoTag: View {
    @Environment(\.theme) private var theme
    private let text: String
    private let tone: StatusTone?

    public init(_ text: String, tone: StatusTone? = nil) {
        self.text = text
        self.tone = tone
    }

    public var body: some View {
        if let tone {
            label.statusGlass(tone, theme: theme, onPhoto: true)
        } else {
            label
                .foregroundStyle(theme.onPhoto)
                .glassSurface(TokenShape(theme.radius.pill), tint: Color.black.opacity(0.25))
        }
    }

    private var label: some View {
        Text(text)
            .controlLabel(size: 11)
            .lineLimit(1)
            .padding(.horizontal, 10)
            .padding(.vertical, 6)
    }
}

/// How something stands (a booking, an invitation) on the page itself: the same
/// glass as the tag on its photo.
public struct StatusPill: View {
    @Environment(\.theme) private var theme
    private let text: String
    /// City Elite's own: the crown, both in the accent.
    private let elite: Bool
    private let tone: StatusTone?

    public init(_ text: String, elite: Bool = false, tone: StatusTone? = nil) {
        self.text = text
        self.elite = elite
        self.tone = tone
    }

    public var body: some View {
        if let tone {
            label.statusGlass(tone, theme: theme, onPhoto: false)
        } else {
            label
                .foregroundStyle(elite ? theme.accent : theme.fg)
                .glassSurface(TokenShape(theme.radius.pill))
        }
    }

    private var label: some View {
        HStack(spacing: 6) {
            if elite { LogoMark(crown: theme.accent, bar: theme.accent).frame(height: 11) }
            Text(text).controlLabel(size: 11).lineLimit(1)
        }
        .padding(.horizontal, 10)
        .padding(.vertical, 6)
    }
}

/// An invitation card: its 16:9 photos (swipe when there are several), an
/// optional tag, then title, brand and the rewards line. `muted` greys the
/// photos (an invitation the member is not eligible for).
public struct PhotoCard: View {
    @Environment(\.theme) private var theme
    private let title: String
    private let subtitle: String
    private let detail: String
    private let tag: String?
    private let tone: StatusTone?
    private let person: Avatar?
    private let seed: Int
    private let images: [URL]
    private let muted: Bool
    private let compact: Bool

    /// `compact`: the grid size (two columns), with smaller type. `person`: whose
    /// it is, on the photo.
    public init(title: String, subtitle: String, detail: String, tag: String? = nil, tone: StatusTone? = nil, person: Avatar? = nil, seed: Int = 0, images: [URL] = [], muted: Bool = false, compact: Bool = false) {
        self.title = title
        self.subtitle = subtitle
        self.detail = detail
        self.tag = tag
        self.tone = tone
        self.person = person
        self.seed = seed
        self.images = images
        self.muted = muted
        self.compact = compact
    }

    public var body: some View {
        VStack(alignment: .leading, spacing: compact ? 8 : 10) {
            PhotoCarousel(images: images, seed: seed, muted: muted)
                .aspectRatio(16 / 9, contentMode: .fit)
                .overlay(alignment: .topLeading) {
                    if let tag {
                        PhotoTag(tag, tone: tone).padding(compact ? 6 : 10)
                    }
                }
                .overlay(alignment: .bottomLeading) {
                    if let person { person.padding(compact ? 8 : 12) }
                }
                .clipShape(TokenShape(compact ? theme.radius.md : theme.radius.lg))
            VStack(alignment: .leading, spacing: compact ? 2 : 4) {
                Text(title)
                    .displayFont(compact ? 16 : 20, relativeTo: compact ? .callout : .title3)
                    .foregroundStyle(theme.fg)
                    .multilineTextAlignment(.leading)
                    .lineLimit(compact ? 2 : nil)
                Text(subtitle)
                    .font(compact ? .caption : .subheadline)
                    .foregroundStyle(theme.fgMuted)
                    .lineLimit(compact ? 1 : nil)
                if !detail.isEmpty {
                    Text(detail)
                        .controlLabel(size: compact ? 9 : 11)
                        .foregroundStyle(theme.accent)
                        .lineLimit(compact ? 2 : nil)
                        .padding(.top, 2)
                }
            }
        }
        .accessibilityElement(children: .combine)
    }
}

/// Photos from the server, swiped one by one with page dots; a greyscale
/// placeholder while loading or when there are none.
public struct PhotoCarousel: View {
    private let images: [URL]
    private let seed: Int
    private let muted: Bool
    @State private var page = 0

    public init(images: [URL], seed: Int = 0, muted: Bool = false) {
        self.images = images
        self.seed = seed
        self.muted = muted
    }

    public var body: some View {
        Group {
            if images.count > 1 {
                TabView(selection: $page) {
                    ForEach(Array(images.enumerated()), id: \.offset) { index, url in
                        RemotePhoto(url: url, seed: seed + index).tag(index)
                    }
                }
                .tabViewStyle(.page(indexDisplayMode: .always))
            } else if let url = images.first {
                RemotePhoto(url: url, seed: seed)
            } else {
                PhotoPlaceholder(seed: seed)
            }
        }
        .saturation(muted ? 0 : 1)
        // Every photo of the gallery, before the first swipe.
        .task(id: images) { PhotoCache.shared.prefetch(images) }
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

/// A round glass button (circles use the `round` radius in every theme).
/// `accent`: a page's own button in its header, its icon in the accent.
public struct GlassIconButton: View {
    @Environment(\.theme) private var theme
    private let systemImage: String
    private let label: String
    private let accent: Bool
    private let action: () -> Void

    public init(_ label: String, systemImage: String, accent: Bool = false, action: @escaping () -> Void) {
        self.label = label
        self.systemImage = systemImage
        self.accent = accent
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
