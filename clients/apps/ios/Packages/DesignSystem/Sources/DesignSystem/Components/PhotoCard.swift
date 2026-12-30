import SwiftUI

/// An invitation or a booking as a photo with its words on it (user decision
/// 2026-12-30), the web's PhotoCard. `muted` greys the photo (an invitation the
/// member is not eligible for).
public struct PhotoCard: View {
    /// `large`: one in a row, twice as wide as high. `small`: two in a row, where
    /// more must fit, a bank card's shape. No card is ever higher than it is wide.
    public enum Shape: Sendable { case large, small }

    /// The flat one lets three stand on a screen (user decision 2026-12-30).
    private var ratio: CGFloat { isSmall ? 8 / 5 : 2 }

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
    private let seed: Int
    private let images: [URL]
    private let muted: Bool

    /// `eyebrow`: a short line above the title, below it on small cards. `person`:
    /// whose it is, at the top left; the tag stands at the right then.
    public init(_ shape: Shape, eyebrow: String, title: String, facts: [Fact] = [], tag: PhotoTag? = nil, person: Avatar? = nil, seed: Int = 0, images: [URL] = [], muted: Bool = false) {
        self.shape = shape
        self.eyebrow = eyebrow
        self.title = title
        self.facts = facts
        self.tag = tag
        self.person = person
        self.seed = seed
        self.images = images
        self.muted = muted
    }

    private var isSmall: Bool { shape == .small }
    private var edge: CGFloat { isSmall ? 9 : 16 }

    public var body: some View {
        Color.clear
            .aspectRatio(ratio, contentMode: .fit)
            .overlay { PhotoCarousel(images: isSmall ? Array(images.prefix(1)) : images, seed: seed, muted: muted, dotsOnTop: true) }
            .overlay { shade }
            .overlay(alignment: .topLeading) { corner }
            .overlay(alignment: .topTrailing) { if person != nil, let tag { tag.padding(edge) } }
            .overlay(alignment: .bottomLeading) { words }
            .clipShape(TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            .contentShape(TokenShape(theme.radius.lg))
            .accessibilityElement(children: .combine)
    }

    /// On a narrow card a long tag gets smaller before it reaches the heart.
    @ViewBuilder
    private var corner: some View {
        if let person { person.padding(edge) } else if let tag { tag.padding(edge).padding(.trailing, isSmall ? 40 : 0) }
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

    @ViewBuilder
    private var words: some View {
        if isSmall { smallWords } else { largeWords }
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

    private var smallWords: some View {
        VStack(alignment: .leading, spacing: 1) {
            Text(title)
                .displayFont(15, relativeTo: .subheadline)
                .multilineTextAlignment(.leading)
                .lineLimit(2)
                .minimumScaleFactor(0.85)
            if !eyebrow.isEmpty { Text(eyebrow).font(.caption2).lineLimit(1).opacity(0.85) }
            ForEach(facts, id: \.self) { Text($0.text).font(.caption2).lineLimit(1).opacity(0.85) }
        }
        .foregroundStyle(theme.onPhoto)
        .padding(10)
        .allowsHitTesting(false)
    }
}

/// Photos from the server, swiped one by one with page dots; a greyscale
/// placeholder while loading or when there are none. `dotsOnTop`: words stand
/// where the dots would be.
public struct PhotoCarousel: View {
    @Environment(\.theme) private var theme
    private let images: [URL]
    private let seed: Int
    private let muted: Bool
    private let dotsOnTop: Bool
    @State private var page = 0

    public init(images: [URL], seed: Int = 0, muted: Bool = false, dotsOnTop: Bool = false) {
        self.images = images
        self.seed = seed
        self.muted = muted
        self.dotsOnTop = dotsOnTop
    }

    public var body: some View {
        Group {
            if images.count > 1 {
                TabView(selection: $page) {
                    ForEach(Array(images.enumerated()), id: \.offset) { index, url in
                        RemotePhoto(url: url, seed: seed + index).tag(index)
                    }
                }
                .tabViewStyle(.page(indexDisplayMode: dotsOnTop ? .never : .always))
                .overlay(alignment: .top) { if dotsOnTop { dots } }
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

    private var dots: some View {
        HStack(spacing: 6) {
            ForEach(images.indices, id: \.self) { i in
                Capsule().fill(theme.onPhoto.opacity(i == page ? 1 : 0.5)).frame(width: i == page ? 16 : 6, height: 6)
            }
        }
        .animation(.snappy(duration: 0.2), value: page)
        .shadow(color: .black.opacity(0.4), radius: 3)
        .padding(.top, 25)
        .allowsHitTesting(false)
        .accessibilityHidden(true)
    }
}
