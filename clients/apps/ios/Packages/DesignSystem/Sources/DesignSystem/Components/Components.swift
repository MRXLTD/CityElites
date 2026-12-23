import SwiftUI
import UIKit

// The first shared components, mirroring packages/ui on the web in look,
// not in markup. Every colour, radius and type choice comes from the theme.

/// A content card: surface, hairline border, the theme's large radius.
public struct Card<Content: View>: View {
    @Environment(\.theme) private var theme
    private let padding: CGFloat
    private let content: Content

    public init(padding: CGFloat = 16, @ViewBuilder content: () -> Content) {
        self.padding = padding
        self.content = content()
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
public struct PrimaryButtonStyle: ButtonStyle {
    @Environment(\.theme) private var theme
    @Environment(\.isEnabled) private var isEnabled

    public init() {}

    public func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .controlLabel(size: 13)
            .frame(maxWidth: .infinity, minHeight: 50)
            .foregroundStyle(theme.actionFg)
            // Not yet usable: solid, a darker shade of the accent, never
            // see-through (user decision 2026-12-18).
            .background {
                TokenShape(theme.radius.control).fill(theme.action)
                    .overlay { if !isEnabled { TokenShape(theme.radius.control).fill(Color.black.opacity(0.55)) } }
            }
            .opacity(configuration.isPressed ? 0.8 : 1)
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
}

public extension ButtonStyle where Self == SecondaryButtonStyle {
    static var secondary: SecondaryButtonStyle { SecondaryButtonStyle() }
    static var secondaryCompact: SecondaryButtonStyle { SecondaryButtonStyle(compact: true) }
}

/// A figure with its label (Home and Desk tiles). `compact`: Home's smaller tiles (user decision 2026-12-18).
public struct StatTile: View {
    @Environment(\.theme) private var theme
    private let value: String
    private let label: String
    private let compact: Bool

    public init(value: String, label: String, compact: Bool = false) {
        self.value = value
        self.label = label
        self.compact = compact
    }

    public var body: some View {
        Card(padding: compact ? 10 : 16) {
            VStack(alignment: .leading, spacing: compact ? 2 : 6) {
                Text(value)
                    .displayFont(compact ? 20 : 34)
                    .foregroundStyle(theme.fg)
                Text(label)
                    .controlLabel(size: compact ? 9 : 11)
                    .foregroundStyle(theme.fgMuted)
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
            }
        }
    }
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
/// one. A City Elite member's wears a ring in the accent and the logo's crown
/// in a bubble, wherever it appears (user decision 2026-12-23); the ring takes
/// no extra room.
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
        if elite {
            photo(size - 4 * ring)
                .frame(width: size, height: size)
                .overlay { Circle().strokeBorder(theme.accent, lineWidth: ring) }
                .overlay(alignment: .bottomTrailing) { bubble }
                .accessibilityHidden(true)
        } else {
            photo(size).accessibilityHidden(true)
        }
    }

    /// The ring's width, and the gap between it and the photo.
    private var ring: CGFloat { max(1.5, (size / 36).rounded()) }

    private var bubble: some View {
        let width = max(15, size * 0.3)
        return LogoMark(crown: theme.bg, bar: theme.bg)
            .frame(width: width * 0.62)
            .frame(width: width, height: width)
            .background(theme.accent, in: Circle())
            .padding(ring)
            .background(theme.bg, in: Circle())
            .offset(x: ring, y: ring)
    }

    private func photo(_ size: CGFloat) -> some View {
        ZStack {
            Text(initials)
                .font(.system(size: size * 0.36, weight: .medium))
                .foregroundStyle(theme.fg)
            if let imageURL {
                AsyncImage(url: imageURL) { phase in
                    if let image = phase.image {
                        image.resizable().scaledToFill()
                    }
                }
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
        .aspectRatio(777 / 517, contentMode: .fit)
        .accessibilityHidden(true)
    }
}

/// The text logo: the name split at its last space or capital, the last part in the accent.
public struct Wordmark: View {
    @Environment(\.theme) private var theme
    private let name: String
    private let size: CGFloat

    public init(_ name: String, size: CGFloat = 22) {
        self.name = name
        self.size = size
    }

    public var body: some View {
        let parts = Self.split(name)
        (Text(parts.lead).foregroundStyle(theme.fg) + Text(parts.accent).foregroundStyle(theme.accent))
            .font(Typography.display(size, theme: theme, relativeTo: .title2))
            .accessibilityLabel(name)
    }

    /// "City Elites" or "CityElites" → City + Elites, as wordmarkParts() on the web.
    static func split(_ name: String) -> (lead: String, accent: String) {
        if let space = name.lastIndex(of: " ") {
            return (String(name[..<space]) + " ", String(name[name.index(after: space)...]))
        }
        if let capital = name.indices.dropFirst().last(where: { name[$0].isUppercase }) {
            return (String(name[..<capital]), String(name[capital...]))
        }
        return (name, "")
    }
}

/// A tag over a photo: glass, small caps text in the photo's text colour.
public struct PhotoTag: View {
    @Environment(\.theme) private var theme
    private let text: String

    public init(_ text: String) {
        self.text = text
    }

    public var body: some View {
        Text(text)
            .controlLabel(size: 11)
            .foregroundStyle(theme.onPhoto)
            .padding(.horizontal, 10)
            .padding(.vertical, 6)
            .glassSurface(TokenShape(theme.radius.pill), tint: Color.black.opacity(0.25))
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
    private let seed: Int
    private let images: [URL]
    private let muted: Bool
    private let compact: Bool

    /// `compact`: the grid size (two columns), with smaller type.
    public init(title: String, subtitle: String, detail: String, tag: String? = nil, seed: Int = 0, images: [URL] = [], muted: Bool = false, compact: Bool = false) {
        self.title = title
        self.subtitle = subtitle
        self.detail = detail
        self.tag = tag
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
                        PhotoTag(tag).padding(compact ? 6 : 10)
                    }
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
    @State private var image: UIImage?

    public init(url: URL, seed: Int = 0) {
        self.url = url
        self.seed = seed
    }

    public var body: some View {
        let shown = image ?? PhotoCache.shared.cached(url)
        Color.clear
            .overlay {
                if let shown {
                    Image(uiImage: shown).resizable().scaledToFill().transition(.opacity)
                } else {
                    PhotoPlaceholder(seed: seed)
                }
            }
            .animation(.easeOut(duration: 0.2), value: shown != nil)
            .clipped()
            .accessibilityHidden(true)
            .task(id: url) {
                if PhotoCache.shared.cached(url) == nil {
                    image = await PhotoCache.shared.load(url)
                }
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
public struct GlassIconButton: View {
    @Environment(\.theme) private var theme
    private let systemImage: String
    private let label: String
    private let action: () -> Void

    public init(_ label: String, systemImage: String, action: @escaping () -> Void) {
        self.label = label
        self.systemImage = systemImage
        self.action = action
    }

    public var body: some View {
        Button(action: action) {
            Image(systemName: systemImage)
                .font(.system(size: 18, weight: .medium))
                .foregroundStyle(theme.fg)
                .frame(width: 48, height: 48)
                .glassSurface(Circle(), interactive: true)
        }
        .buttonStyle(.plain)
        .accessibilityLabel(label)
    }
}

/// The member card face, with the theme's (or a finish's) gradient and ink.
public struct MemberCardFace: View {
    @Environment(\.theme) private var theme
    private let name: String
    private let cardNumber: String
    private let tier: String
    private let finish: CardFinishTokens?

    public init(name: String, cardNumber: String, tier: String, finish: CardFinishTokens? = nil) {
        self.name = name
        self.cardNumber = cardNumber
        self.tier = tier
        self.finish = finish
    }

    public var body: some View {
        let ink = finish?.ink.color ?? theme.onMemberCard
        let shape = TokenShape(theme.radius.member)
        VStack(alignment: .leading) {
            HStack {
                Text(tier)
                    .controlLabel(size: 11)
                    .foregroundStyle(finish?.edge.color ?? theme.memberCardEdge)
                    .padding(.horizontal, 10)
                    .padding(.vertical, 5)
                    .background(ink, in: Capsule())
                Spacer()
            }
            Spacer()
            Text(name)
                .displayFont(22)
                .foregroundStyle(ink)
            Text(cardNumber)
                .font(.system(size: 15, weight: .medium, design: .monospaced))
                .foregroundStyle(ink.opacity(0.8))
        }
        .padding(22)
        .frame(maxWidth: .infinity)
        .aspectRatio(1.586, contentMode: .fit)
        .background {
            // The shadow belongs to the card's shape only, not to its badge and text.
            shape
                .fill((finish?.background ?? theme.tokens.memberCard).gradient)
                .overlay { if let finish { CardFinishGlow(finish).clipShape(shape) } }
                .shadow(theme.tokens.shadow.lg, theme: theme)
        }
        .accessibilityElement(children: .combine)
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
