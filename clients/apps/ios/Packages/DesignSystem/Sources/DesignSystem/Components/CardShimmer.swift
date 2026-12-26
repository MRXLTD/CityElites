import SwiftUI

/// The light over a member card, under its words and code (the web's
/// CardShimmer.tsx; Holo and Glitter redone 2026-12-25, user decision):
/// sheen (a soft band of light, milder on dark cards), holo (a band of light in
/// all its colours, once softly over the card and once through engraved lines),
/// glitter (a mosaic of facets in the card's own tones, with sparks that light
/// up one after another) or matte (nothing). Clip it to the card's shape.
public struct CardShimmer: View {
    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    @Environment(\.displayScale) private var displayScale
    @State private var light = CardLight()
    private let style: String
    private let finish: CardFinishTokens
    private let seed: String
    private let quiet: CGRect?

    /// `seed` scatters the glitter (the member's handle); `quiet` is where the
    /// card's code stands, which stays free of sparks.
    public init(_ style: String, finish: CardFinishTokens, seed: String, quiet: CGRect? = nil) {
        self.style = style
        self.finish = finish
        self.seed = seed
        self.quiet = quiet
    }

    public var body: some View {
        GeometryReader { geo in
            if style != "sheen", style != "holo", style != "glitter" {
                Color.clear
            } else if let rest = CardLight.fixed ?? (reduceMotion ? CardLight.rest : nil) {
                layer(at: CGPoint(x: rest, y: 0), size: geo.size)
            } else {
                TimelineView(.animation(minimumInterval: 1 / 60)) { context in
                    layer(at: light.place(at: context.date), size: geo.size)
                }
            }
        }
        .allowsHitTesting(false)
        .accessibilityHidden(true)
        .onAppear { if !reduceMotion { light.start() } }
        .onDisappear { light.stop() }
    }

    /// Where a pattern that repeats after one turn stands, -0.5 … 0.5.
    private static func place(_ at: CGPoint) -> Double {
        let turns = 0.9 * (at.x + at.y)
        return turns - turns.rounded(.down) - 0.5
    }

    @ViewBuilder
    private func layer(at: CGPoint, size: CGSize) -> some View {
        let place = Self.place(at)
        ZStack {
            switch style {
            case "holo":
                holo(place, size)
            case "glitter":
                Image(uiImage: CardArt.facets(finish, short: min(size.width, size.height), scale: displayScale))
                    .resizable(resizingMode: .tile)
                band(place, size, strength: finish.light.dark ? 0.12 : 0.42)
                // Small tilts already light other facets.
                Sparks(at: CGPoint(x: at.x * 3, y: at.y * 3), sparks: sparks(size), looks: CardArt.looks(dark: finish.light.dark))
                    // The band is larger than the card, and the stack would make the canvas as large: every spark up and to the left.
                    .frame(width: size.width, height: size.height)
            default:
                band(place, size, strength: finish.light.dark ? 0.2 : 0.62)
            }
        }
        .frame(width: size.width, height: size.height)
        .clipped()
    }

    /// A soft band of light that crosses the card; out of sight when it starts again.
    private func band(_ place: Double, _ size: CGSize, strength: Double) -> some View {
        let width = size.width * 1.6
        let height = size.height * 1.8
        let angle = 105 * Double.pi / 180
        let dx = sin(angle)
        let dy = -cos(angle)
        let half = (width * abs(dx) + height * abs(dy)) / 2
        let from = UnitPoint(x: 0.5 - dx * half / width, y: 0.5 - dy * half / height)
        let to = UnitPoint(x: 0.5 + dx * half / width, y: 0.5 + dy * half / height)
        let side = Color.white.opacity(strength * 0.4)
        let stops: [Gradient.Stop] = [
            .init(color: .white.opacity(0), location: 0.36),
            .init(color: side, location: 0.44),
            .init(color: .white.opacity(strength), location: 0.5),
            .init(color: side, location: 0.56),
            .init(color: .white.opacity(0), location: 0.64),
        ]
        return LinearGradient(stops: stops, startPoint: from, endPoint: to)
            .frame(width: width, height: height)
            .offset(x: place * 1.2 * width)
    }

    private func holo(_ place: Double, _ size: CGSize) -> some View {
        let short = min(size.width, size.height)
        return ZStack {
            bandOfColour(.wash, place, short)
            bandOfColour(.line, place, short)
                .frame(width: size.width, height: size.height)
                .mask { Image(uiImage: CardArt.lines(size, scale: displayScale)).resizable() }
        }
    }

    private func bandOfColour(_ layer: CardArt.Layer, _ place: Double, _ short: CGFloat) -> some View {
        let length = short * 1.55 * CGFloat(CardArt.bands)
        return Image(uiImage: CardArt.holo(finish, layer))
            .resizable()
            .interpolation(.high)
            .frame(width: short * 2.16, height: length)
            .offset(y: place / Double(CardArt.bands) * length)
            .rotationEffect(.degrees(-29))
    }

    private func sparks(_ size: CGSize) -> [CardArt.Spark] {
        CardArt.sparks(size, seed: seed, quiet: quiet)
    }
}

/// The sparks the light meets now, each as bright as it is near to the facet's own angle.
private struct Sparks: View {
    let at: CGPoint
    let sparks: [CardArt.Spark]
    let looks: [UIImage]

    var body: some View {
        let images = looks.map { Image(uiImage: $0) }
        let near = CardArt.near * CardArt.near
        let blind = CardArt.blind
        Canvas { context, _ in
            let looks = images.map { context.resolve($0) }
            for spark in sparks {
                let x = Self.apart(at.x, spark.meets.x)
                let y = Self.apart(at.y, spark.meets.y)
                let away = x * x + y * y
                guard away < blind else { continue }
                context.opacity = exp(-away / near)
                context.draw(looks[spark.look], in: spark.frame)
            }
        }
    }

    /// How far two places of the light are from each other, in turns: at most a half.
    private nonisolated static func apart(_ a: Double, _ b: Double) -> Double {
        let d = abs(a - a.rounded(.down) - b)
        return d > 0.5 ? 1 - d : d
    }
}
