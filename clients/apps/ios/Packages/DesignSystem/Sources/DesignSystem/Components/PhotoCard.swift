import SwiftUI

/// An invitation or a booking as a photo with its words (user decision
/// 2026-12-30), the web's PhotoCard. There are these two alone, everywhere: large
/// ones and small ones; people stand on squares. `muted` greys the photo (an
/// invitation the member is not eligible for).
public struct PhotoCard: View {
    /// `large`: one in a row, twice as wide as high, its words on the photo, the next
    /// photos beside the cover. `swipe`: the same, narrower and a little higher, one of a
    /// row to swipe. `small`: two in a row, the photo clear and the words below it.
    public enum Shape: Sendable { case large, swipe, small }

    /// What else there is to know, with its icon.
    public struct Fact: Hashable, Sendable {
        let systemImage: String
        let text: String

        public init(_ text: String, systemImage: String) {
            self.text = text
            self.systemImage = systemImage
        }
    }

    @Environment(\.theme) private var theme
    private let shape: Shape
    private let eyebrow: String
    private let title: String
    private let facts: [Fact]
    private let tag: PhotoTag?
    private let person: Avatar?
    private let isTagRight: Bool
    private let initials: String
    private let seed: Int
    private let images: [URL]
    private let muted: Bool

    /// `eyebrow`: a short line above the title, below it on small cards. `person`:
    /// whose it is, at the top left; the tag stands at the right then, or with
    /// `tagRight`. `initialsOf`: whose initials stand there without a photo.
    public init(_ shape: Shape, eyebrow: String = "", title: String, facts: [Fact] = [], tag: PhotoTag? = nil, person: Avatar? = nil, tagRight: Bool = false, initialsOf name: String? = nil, seed: Int = 0, images: [URL] = [], muted: Bool = false) {
        self.shape = shape
        self.eyebrow = eyebrow
        self.title = title
        self.facts = facts
        self.tag = tag
        self.person = person
        isTagRight = tagRight || person != nil
        initials = (name ?? "").split(separator: " ").prefix(2).compactMap { $0.first.map(String.init) }.joined().uppercased()
        self.seed = seed
        self.images = images
        self.muted = muted
    }

    private var isSmall: Bool { shape == .small }
    private var ratio: CGFloat {
        switch shape {
        case .large: return 2
        case .swipe: return 16 / 9
        case .small: return 8 / 5
        }
    }

    public var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            picture
            if isSmall { smallWords }
        }
        .contentShape(TokenShape(theme.radius.lg))
        .accessibilityElement(children: .combine)
    }

    private var picture: some View {
        let edge: CGFloat = isSmall ? 9 : 14
        return Color.clear
            .aspectRatio(ratio, contentMode: .fit)
            .overlay { GeometryReader { place in inside(place.size) } }
            .overlay(alignment: .topLeading) { corner(edge) }
            .overlay(alignment: .topTrailing) { if isTagRight, let tag { tag.padding(edge) } }
            .clipShape(TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }

    /// The next photos, beside the cover: nothing to swipe on a card, all of them once it is open.
    private var beside: [URL] { shape == .large ? Array(images.dropFirst().prefix(2)) : [] }

    private func inside(_ size: CGSize) -> some View {
        let gap: CGFloat = 4
        let side: CGFloat = beside.isEmpty ? 0 : (size.width * 0.24).rounded()
        let wide: CGFloat = beside.isEmpty ? size.width : size.width - side - gap
        return HStack(spacing: gap) {
            cover
                .overlay { if !isSmall { shade } }
                .overlay(alignment: .bottomLeading) { if !isSmall { largeWords } }
                .frame(width: wide, height: size.height)
                .clipped()
            if !beside.isEmpty { besides.frame(width: side, height: size.height) }
        }
        .background(theme.bg)
    }

    @ViewBuilder
    private var cover: some View {
        if let first = images.first {
            RemotePhoto(url: first, seed: seed).saturation(muted ? 0 : 1)
        } else if !initials.isEmpty {
            theme.surfaceRaised.overlay {
                Text(initials).displayFont(52).foregroundStyle(theme.fgSubtle).padding(.bottom, 36).accessibilityHidden(true)
            }
        } else {
            PhotoPlaceholder(seed: seed)
        }
    }

    private var besides: some View {
        VStack(spacing: 4) {
            ForEach(Array(beside.enumerated()), id: \.offset) { at, url in
                RemotePhoto(url: url, seed: seed + at + 1)
                    .saturation(muted ? 0 : 1)
                    .overlay { if at == 1, images.count > 3 { others } }
            }
        }
    }

    private var others: some View {
        theme.scrim.opacity(0.6)
            .overlay { Text("+\(images.count - 3)").displayFont(18, relativeTo: .headline).foregroundStyle(theme.onPhoto) }
            .accessibilityHidden(true)
    }

    /// On a narrow card a long tag gets smaller before it reaches the heart.
    @ViewBuilder
    private func corner(_ edge: CGFloat) -> some View {
        if let person { person.padding(edge) } else if let tag, !isTagRight { tag.padding(edge).padding(.trailing, isSmall ? 40 : 0) }
    }

    /// Dark enough under the words on any photo.
    private var shade: some View {
        let dark: Color = theme.scrim
        let stops: [Gradient.Stop] = [
            .init(color: dark, location: 0),
            .init(color: dark.opacity(0.72), location: 0.4),
            .init(color: dark.opacity(0), location: 0.85),
        ]
        return LinearGradient(stops: stops, startPoint: .bottom, endPoint: .top).allowsHitTesting(false)
    }

    private var largeWords: some View {
        VStack(alignment: .leading, spacing: 4) {
            if !eyebrow.isEmpty { Text(eyebrow).controlLabel(size: 11).lineLimit(1).opacity(0.85) }
            Text(title)
                .displayFont(21, relativeTo: .title3)
                .multilineTextAlignment(.leading)
                .lineLimit(2)
            if !facts.isEmpty { factLines }
        }
        .foregroundStyle(theme.onPhoto)
        .padding(16)
        .allowsHitTesting(false)
    }

    /// One line: what does not fit beside the others is left out, the first ones matter most.
    private var factLines: some View {
        ViewThatFits(in: .horizontal) {
            factRow(facts.count)
            factRow(2)
            factRow(1)
        }
    }

    private func factRow(_ count: Int) -> some View {
        HStack(spacing: 16) { ForEach(Array(facts.prefix(count)), id: \.self) { line($0) } }
    }

    private func line(_ fact: Fact) -> some View {
        HStack(spacing: 6) {
            Image(systemName: fact.systemImage).font(.system(size: 13)).accessibilityHidden(true)
            Text(fact.text).font(.subheadline).lineLimit(1)
        }
    }

    /// Half a phone is too narrow for words on a photo: they stand below it.
    private var smallWords: some View {
        VStack(alignment: .leading, spacing: 2) {
            Text(title)
                .displayFont(17, relativeTo: .headline)
                .foregroundStyle(theme.fg)
                .multilineTextAlignment(.leading)
                .lineLimit(2)
            if !eyebrow.isEmpty { Text(eyebrow).lineLimit(1) }
            if !facts.isEmpty { Text(facts.map(\.text).joined(separator: " · ")).lineLimit(1) }
        }
        .font(.subheadline)
        .foregroundStyle(theme.fgMuted)
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// Large cards in one row to swipe, or in two once there are more than two of them;
/// the next one peeks in at the edge (user decision 2026-12-30).
public struct SwipeCards<Item: Identifiable, Tile: View>: View {
    private let items: [Item]
    private let isTwo: Bool
    private let end: () -> Void
    private let tile: (Item) -> Tile

    public static var width: CGFloat { 272 }
    private static var height: CGFloat { width * 9 / 16 }
    private static var gap: CGFloat { 12 }

    /// `end`: the last ones are being reached.
    public init(_ items: [Item], two: Bool = false, end: @escaping () -> Void = {}, @ViewBuilder tile: @escaping (Item) -> Tile) {
        self.items = items
        isTwo = two && items.count > 2
        self.end = end
        self.tile = tile
    }

    public var body: some View {
        let rows: Int = isTwo ? 2 : 1
        let columns: [Int] = Array(stride(from: 0, to: items.count, by: rows))
        ScrollView(.horizontal, showsIndicators: false) {
            LazyHStack(alignment: .top, spacing: Self.gap) {
                ForEach(columns, id: \.self) { first in
                    VStack(spacing: Self.gap) {
                        ForEach(items[first ..< min(first + rows, items.count)]) { tile($0) }
                    }
                    .frame(width: Self.width)
                    .onAppear { if first >= (columns.dropLast(2).last ?? 0) { end() } }
                }
            }
            .scrollTargetLayout()
        }
        .scrollTargetBehavior(.viewAligned)
        // A lazy row would not know how high it is inside pages that lie side by side.
        .frame(height: Self.height * CGFloat(rows) + Self.gap * CGFloat(rows - 1))
        .contentMargins(.horizontal, 20, for: .scrollContent)
        .padding(.horizontal, -20)
    }
}
