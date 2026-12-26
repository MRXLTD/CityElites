import SwiftUI

/// The mosaic of Home and the Desk (user decision 2026-12-26): how high a tile
/// is, in rows. A row grows with the member's text size.
public enum TileHeight {
    /// One row: a number.
    case number
    /// Two rows and the gap between them: a photo, the card, Scan.
    case tall

    /// Between tiles, both ways.
    public static let gap: CGFloat = 12
}

private struct TileFrame: ViewModifier {
    @ScaledMetric(relativeTo: .body) private var row: CGFloat = 112
    let height: TileHeight

    func body(content: Content) -> some View {
        content.frame(maxWidth: .infinity).frame(height: height == .tall ? row * 2 + TileHeight.gap : row)
    }
}

private struct TileEdge: ViewModifier {
    @Environment(\.theme) private var theme

    func body(content: Content) -> some View {
        content
            .clipShape(TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            .contentShape(TokenShape(theme.radius.lg))
    }
}

/// The accent with the folds of the site's artwork, their light and dark only.
public struct AccentFolds: View {
    @Environment(\.theme) private var theme

    public init() {}

    public var body: some View {
        theme.action
            .overlay {
                Image("Folds", bundle: .module).resizable().scaledToFill()
                    .blendMode(.hardLight)
                    .allowsHitTesting(false)
            }
            .clipped()
            .compositingGroup()
            .accessibilityHidden(true)
    }
}

/// The large tile's place while the page loads. It stands still: Apple's test tool
/// waits for anything that moves for ever.
public struct TilePlaceholder: View {
    @Environment(\.theme) private var theme

    public init() {}

    public var body: some View {
        theme.surfaceRaised
            .modifier(TileFrame(height: .tall))
            .modifier(TileEdge())
            .accessibilityElement()
            .accessibilityLabel("Loading")
    }
}

/// A photo with what it is about on it. `hero`: the large one that comes first,
/// with room for a button below its words when `hasButton`.
public struct PhotoTile: View {
    @Environment(\.theme) private var theme
    private let image: URL?
    private let person: String?
    private let tag: String
    private let title: String
    private let detail: String
    private let hero: Bool
    private let hasButton: Bool

    /// `person`: whose initials stand there without a photo.
    public init(image: URL?, person: String? = nil, tag: String, title: String, detail: String = "", hero: Bool = false, hasButton: Bool = false) {
        self.image = image
        self.person = person
        self.tag = tag
        self.title = title
        self.detail = detail
        self.hero = hero
        self.hasButton = hasButton
    }

    public var body: some View {
        photo
            .overlay { shade }
            .overlay(alignment: .topLeading) { PhotoTag(tag).padding(12) }
            .overlay(alignment: .bottomLeading) { words }
            .modifier(TileFrame(height: .tall))
            .modifier(TileEdge())
            .accessibilityElement(children: .combine)
    }

    @ViewBuilder
    private var photo: some View {
        if let image {
            // Grey until it is there, as the tile itself while the page loads.
            theme.surfaceRaised.overlay { RemotePhoto(url: image, placeholder: false) }
        } else if let person {
            theme.surfaceRaised.overlay {
                Text(initials(person)).displayFont(56).foregroundStyle(theme.fgSubtle).padding(.bottom, 40).accessibilityHidden(true)
            }
        } else {
            PhotoPlaceholder(seed: 0)
        }
    }

    /// Dark enough under the words on any photo.
    private var shade: some View {
        let dark: Color = theme.scrim
        let stops: [Gradient.Stop] = [
            .init(color: dark, location: 0),
            .init(color: dark.opacity(0.8), location: 0.4),
            .init(color: dark.opacity(0), location: 0.78),
        ]
        return LinearGradient(stops: stops, startPoint: .bottom, endPoint: .top).allowsHitTesting(false)
    }

    private var words: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(title)
                .displayFont(hero ? 24 : 17, relativeTo: hero ? .title2 : .headline)
                .multilineTextAlignment(.leading)
                .lineLimit(2)
            if !detail.isEmpty {
                Text(detail).font(hero ? .subheadline : .footnote).opacity(0.85).lineLimit(1)
            }
        }
        .foregroundStyle(theme.onPhoto)
        .padding(hero ? 16 : 14)
        .padding(.bottom, hasButton ? 48 : 0)
    }

    private func initials(_ name: String) -> String {
        name.split(separator: " ").prefix(2).compactMap { $0.first.map(String.init) }.joined().uppercased()
    }
}

/// A number and what it counts. `accent`: it stands out, on the folds.
public struct NumberTile: View {
    @Environment(\.theme) private var theme
    private let value: String
    private let label: String
    private let accent: Bool

    public init(_ value: String, _ label: String, accent: Bool = false) {
        self.value = value
        self.label = label
        self.accent = accent
    }

    public var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            Text(value)
                .displayFont(34, relativeTo: .largeTitle)
                .foregroundStyle(accent ? theme.actionFg : theme.fg)
            Spacer(minLength: 4)
            Text(label)
                .font(.subheadline)
                .foregroundStyle(accent ? theme.actionFg : theme.fgMuted)
        }
        .lineLimit(1)
        .minimumScaleFactor(0.7)
        .padding(16)
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .leading)
        .background { if accent { AccentFolds() } else { theme.surface } }
        .modifier(TileFrame(height: .number))
        .modifier(TileEdge())
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(label): \(value)")
    }
}

/// One thing to do, twice as high as a number: an icon above its word.
public struct ActionTile: View {
    @Environment(\.theme) private var theme
    private let label: String
    private let systemImage: String

    public init(_ label: String, systemImage: String) {
        self.label = label
        self.systemImage = systemImage
    }

    public var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            Image(systemName: systemImage).font(.system(size: 26, weight: .medium))
            Spacer(minLength: 8)
            Text(label).displayFont(26, relativeTo: .title2).lineLimit(2).minimumScaleFactor(0.7)
        }
        .foregroundStyle(theme.actionFg)
        .padding(16)
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .leading)
        .background { AccentFolds() }
        .modifier(TileFrame(height: .tall))
        .modifier(TileEdge())
    }
}

/// The member's own card, in its finish: the status, the title and the number.
public struct CardTile: View {
    @Environment(\.theme) private var theme
    private let title: String
    private let status: String
    private let number: String
    private let finish: CardFinishTokens?
    private let elite: Bool

    public init(_ title: String, status: String, number: String, finish: String, elite: Bool) {
        self.title = title
        self.status = status
        self.number = number
        self.finish = Tokens.cardFinishes.first { $0.name == finish }
        self.elite = elite
    }

    private var ink: Color { finish?.ink.color ?? theme.onMemberCard }

    public var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            HStack(spacing: 6) {
                if elite { LogoMark(crown: ink, bar: ink).frame(height: 11) }
                Text(status).controlLabel(size: 11)
            }
            Spacer(minLength: 8)
            Text(title).displayFont(24, relativeTo: .title2).lineLimit(1).minimumScaleFactor(0.7)
            Text(number).font(.subheadline).monospacedDigit().lineLimit(1).minimumScaleFactor(0.7)
        }
        .foregroundStyle(ink)
        .padding(16)
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .leading)
        .background { paper }
        .modifier(TileFrame(height: .tall))
        .modifier(TileEdge())
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(title)
    }

    private var paper: some View {
        Rectangle()
            .fill((finish?.background ?? theme.tokens.memberCard).gradient)
            .overlay { if let finish { CardFinishGlow(finish) } }
    }
}
