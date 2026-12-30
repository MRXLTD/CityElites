import SwiftUI
import UIKit

/// The pictures the light on a member card is made of (the web's cardFoil.ts,
/// the same colours and formulas). Each is painted once and only moves; the
/// glitter's sparks are drawn for each place of the light.
@MainActor
enum CardArt {
    /// Bands of the Holo's light on one picture: enough to cover the card wherever they are on their way.
    static let bands = 3
    /// The card's longer side for a short side of 1.
    private static let long = 1.586

    private static let kept: NSCache<NSString, UIImage> = {
        let cache = NSCache<NSString, UIImage>()
        cache.countLimit = 8
        return cache
    }()

    private static func keep(_ name: String, _ make: () -> UIImage) -> UIImage {
        if let image = kept.object(forKey: name as NSString) { return image }
        let image = make()
        kept.setObject(image, forKey: name as NSString)
        return image
    }

    private static func parts(_ colour: UInt32) -> [Double] {
        let shifts: [UInt32] = [24, 16, 8, 0]
        return shifts.map { shift in
            let part = (colour >> shift) & 0xFF
            return Double(part) / 255
        }
    }

    private static func cg(_ colour: UInt32, alpha: Double = 1) -> CGColor {
        let c = parts(colour)
        return CGColor(srgbRed: c[0], green: c[1], blue: c[2], alpha: c[3] * alpha)
    }

    // MARK: - Holo

    enum Layer: String { case wash, line }

    /// The Holo's light: the card's own hue, once around the wheel and back, white where it is strongest.
    static func holo(_ finish: CardFinishTokens, _ layer: Layer) -> UIImage {
        keep("holo-\(finish.name)-\(layer.rawValue)") {
            let stops = (layer == .wash ? finish.light.wash : finish.light.line).map(parts)
            let width = 64
            let length = 256
            var band = [UInt8](repeating: 0, count: width * length * 4)
            for y in 0 ..< length {
                for x in 0 ..< width {
                    let colour = light(stops, across: Double(x) / Double(width), along: Double(y) / Double(length))
                    let at = (y * width + x) * 4
                    for i in 0 ..< 3 { band[at + i] = UInt8((colour[i] * colour[3] * 255).rounded()) }
                    band[at + 3] = UInt8((colour[3] * 255).rounded())
                }
            }
            var all: [UInt8] = []
            for _ in 0 ..< bands { all += band }
            guard let data = CGDataProvider(data: Data(all) as CFData),
                  let space = CGColorSpace(name: CGColorSpace.sRGB),
                  let image = CGImage(
                      width: width, height: length * bands, bitsPerComponent: 8, bitsPerPixel: 32, bytesPerRow: width * 4,
                      space: space, bitmapInfo: CGBitmapInfo(rawValue: CGImageAlphaInfo.premultipliedLast.rawValue),
                      provider: data, decode: nil, shouldInterpolate: true, intent: .defaultIntent
                  )
            else { return UIImage() }
            return UIImage(cgImage: image)
        }
    }

    /// The colour at a place in one band: its front is a soft wave, not a ruler's edge.
    private static func light(_ stops: [[Double]], across: Double, along: Double) -> [Double] {
        let tau = Double.pi * 2
        let slow = 0.075 * sin(tau * (0.85 * across + 0.1))
        let quick = 0.022 * sin(tau * (1.9 * across - along))
        let turns = along + slow + quick
        // The last part of the way is the faint light between two bands: from the end of
        // the one to the beginning of the next, never the bare card (user decision 2026-12-30).
        let t = (turns - turns.rounded(.down)) * 1.18
        guard let first = stops.first, let last = stops.last, stops.count > 1 else { return [0, 0, 0, 0] }
        let half = 0.5 / Double(stops.count)
        let gap = 0.18 + 2 * half
        var from = last
        var to = first
        var by: Double
        if t >= 1 - half {
            by = min(1, (t - 1 + half) / gap)
        } else if t < half {
            by = (0.18 + half + t) / gap
        } else {
            let place = t * Double(stops.count) - 0.5
            let before = Int(place)
            from = stops[before]
            to = stops[min(stops.count - 1, before + 1)]
            by = place - Double(before)
        }
        by = min(1, max(0, by))
        return (0 ..< 4).map { from[$0] + (to[$0] - from[$0]) * by }
    }

    /// The engraved lines the Holo shows through: contours that flow across the
    /// card (clients/scripts/card-lines.mjs), quieter towards the name and the code.
    static func lines(_ size: CGSize, scale: CGFloat) -> UIImage {
        keep("lines-\(Int(size.width))x\(Int(size.height))") {
            let format = UIGraphicsImageRendererFormat()
            format.scale = scale
            return UIGraphicsImageRenderer(size: size, format: format).image { renderer in
                let g = renderer.cgContext
                let short = Double(min(size.width, size.height))
                let end = Double(size.width) / short + 0.05
                g.setLineWidth(short / 330)
                g.setStrokeColor(CGColor(gray: 0, alpha: 1))
                let last = Double(size.height) / short + 0.55 * long + 0.2
                let step = (end + 0.05) / 60
                var start = -0.25
                while start < last {
                    g.move(to: point(-0.05, start, short))
                    for i in 1 ... 60 { g.addLine(to: point(-0.05 + step * Double(i), start, short)) }
                    start += 1 / 58.0
                }
                g.strokePath()
                g.setBlendMode(.destinationIn)
                let fade = [CGColor(gray: 0, alpha: 1), CGColor(gray: 0, alpha: 0.55)] as CFArray
                if let gradient = CGGradient(colorsSpace: nil, colors: fade, locations: [0.3, 0.75]) {
                    g.drawLinearGradient(gradient, start: .zero, end: CGPoint(x: 0, y: size.height), options: [.drawsBeforeStartLocation, .drawsAfterEndLocation])
                }
            }
        }
    }

    private static func point(_ u: Double, _ start: Double, _ short: Double) -> CGPoint {
        let wide = 0.1 * sin(4.4 * u + 2.3 * start)
        let fine = 0.05 * sin(8.5 * u - 3.1 * start)
        let v = start - 0.55 * u - wide - fine
        return CGPoint(x: u * short, y: v * short)
    }

    // MARK: - Glitter

    /// The card's short side the glitter is drawn for; on other sizes everything scales.
    static let drawnFor = 340.0
    private static let columns = 72
    private static let rows = 84
    private static let levels = 5

    private struct Kind {
        let share: Double
        let tone: UInt32
        let from: Double
        let to: Double
    }

    /// The glitter's bed: a closed mosaic of tiny facets that shade the finish
    /// under them, some deep, some bright. One tile, repeated without a seam.
    static func facets(_ finish: CardFinishTokens, short: CGFloat, scale: CGFloat) -> UIImage {
        keep("facets-\(finish.name)-\(Int(short))") {
            let cell = 2.6 * Double(short) / drawnFor * Double(scale)
            let size = CGSize(width: (Double(columns) * cell).rounded(), height: (Double(rows) * cell * 0.87).rounded())
            let format = UIGraphicsImageRendererFormat()
            format.scale = 1
            let tile = UIGraphicsImageRenderer(size: size, format: format).image { renderer in
                paintFacets(renderer.cgContext, size, finish.light)
            }
            return tile.cgImage.map { UIImage(cgImage: $0, scale: scale, orientation: .up) } ?? tile
        }
    }

    private static func paintFacets(_ g: CGContext, _ size: CGSize, _ light: CardLightTokens) {
        let kinds: [Kind] = light.dark
            ? [Kind(share: 0.45, tone: light.deep, from: 0.1, to: 0.4), Kind(share: 0.41, tone: light.bright, from: 0.05, to: 0.21), Kind(share: 0.14, tone: light.bright, from: 0.22, to: 0.52)]
            : [Kind(share: 0.42, tone: light.deep, from: 0.05, to: 0.22), Kind(share: 0.42, tone: light.bright, from: 0.1, to: 0.4), Kind(share: 0.09, tone: light.deep, from: 0.24, to: 0.36), Kind(share: 0.07, tone: light.bright, from: 0.55, to: 0.9)]
        var random = SeededRandom("facets")
        var corners: [CGPoint] = []
        for _ in 0 ..< rows * columns {
            let dx = (random.next() - 0.5) * 0.55
            let dy = (random.next() - 0.5) * 0.5
            corners.append(CGPoint(x: dx, y: dy))
        }
        var shades: [Int] = []
        for _ in 0 ..< rows * columns * 2 {
            var left = random.next()
            var kind = kinds.count - 1
            for (i, k) in kinds.enumerated() {
                left -= k.share
                if left < 0 { kind = i; break }
            }
            shades.append(kind * levels + Int(random.next() * Double(levels)))
        }
        func index(_ row: Int, _ col: Int) -> Int { ((row + rows) % rows) * columns + (col + columns) % columns }
        func corner(_ row: Int, _ col: Int) -> CGPoint {
            let moved = corners[index(row, col)]
            let x = Double(col) + (row & 1 == 1 ? 0.5 : 0) + moved.x
            let y = Double(row) + moved.y
            return CGPoint(x: x * size.width / Double(columns), y: y * size.height / Double(rows))
        }
        let paths = (0 ..< kinds.count * levels).map { _ in CGMutablePath() }
        for row in -1 ... rows {
            for col in -1 ... columns {
                let next = col + (row & 1)
                let b = corner(row, col + 1)
                let c = corner(row + 1, next)
                paths[shades[index(row, col) * 2]].addLines(between: [corner(row, col), b, c])
                paths[shades[index(row, col) * 2]].closeSubpath()
                paths[shades[index(row, col) * 2 + 1]].addLines(between: [b, corner(row + 1, next + 1), c])
                paths[shades[index(row, col) * 2 + 1]].closeSubpath()
            }
        }
        for (i, path) in paths.enumerated() {
            let kind = kinds[i / levels]
            let step = (Double(i % levels) + 0.5) / Double(levels)
            g.setFillColor(cg(kind.tone, alpha: kind.from + (kind.to - kind.from) * step))
            g.addPath(path)
            g.fillPath()
        }
    }

    /// One spark: a facet at its own angle, which flashes when the light meets it.
    struct Spark {
        let frame: CGRect
        /// Where the light has to stand for it, in turns.
        let meets: CGPoint
        let look: Int
    }

    /// How near (in turns) the light has to be to a facet's own angle.
    static let near = 0.18
    static let blind = -near * near * log(0.06)

    /// The sparks over the bed. The member's handle scatters them, the same way
    /// as on the web; none falls on `quiet`, the card's code: a spark in it can
    /// keep a scanner from reading it.
    static func sparks(_ size: CGSize, seed: String, quiet: CGRect?) -> [Spark] {
        let name = "\(seed) \(size) \(quiet.map { "\($0)" } ?? "")"
        if let known = scattered[name] { return known }
        if scattered.count > 12 { scattered = [:] }
        let sparks = scatter(size, seed: seed, quiet: quiet)
        scattered[name] = sparks
        return sparks
    }

    /// Scattered once for each card, not for every moment of the drawing.
    private static var scattered: [String: [Spark]] = [:]

    private static func scatter(_ size: CGSize, seed: String, quiet: CGRect?) -> [Spark] {
        let unit = Double(min(size.width, size.height)) / drawnFor
        let area = Double(size.width * size.height) / (unit * unit)
        var random = SeededRandom(seed)
        var all: [Spark] = []
        func add(star: Bool) {
            let x = random.next() * Double(size.width)
            let y = random.next() * Double(size.height)
            let meets = CGPoint(x: random.next(), y: random.next())
            let draw = random.next()
            let big = 9 + 12 * draw
            let small = (1.1 + 2 * draw * draw * draw) * 6.8
            let side = (star ? big : small) * unit
            let look = star ? glows.count : Int(random.next() * Double(glows.count))
            let near = side / 3 + 4 * unit
            if let quiet, quiet.insetBy(dx: -near, dy: -near).contains(CGPoint(x: x, y: y)) { return }
            let frame = CGRect(x: x - side / 2, y: y - side / 2, width: side, height: side)
            all.append(Spark(frame: frame, meets: meets, look: look))
        }
        for _ in 0 ..< Int((area / 36).rounded()) { add(star: false) }
        for _ in 0 ..< Int((area / 3800).rounded()) { add(star: true) }
        return all
    }

    /// Warm and cool glows round the sparks of a dark card; on a light one they are plain white.
    private static let glows: [UInt32] = [0xFFDBB3FF, 0xB8E6FFFF, 0xFFCCE6FF, 0xCCFFE6FF, 0xFFFFFFFF, 0xE0D1FFFF]
    private static let sprite = 96.0

    /// Each spark's look, and the star's last.
    static func looks(dark: Bool) -> [UIImage] {
        let half = sprite / 2
        let facet = half / 3.4
        var all: [UIImage] = []
        for (i, glow) in glows.enumerated() {
            let corners = 5 + i % 2
            let spark = keep("spark-\(dark)-\(i)") {
                paintSprite(glow: facet * (dark ? 3.4 : 2.7), colour: dark ? glow : 0xFFFF_FFFF, strength: dark ? 0.6 : 0.8, corners: corners) { k in
                    let part = Double(k) / Double(corners)
                    let uneven = Double((k * 7 + i) % 3)
                    return (angle: Double(i) + part * 2 * Double.pi, radius: facet * (0.78 + 0.11 * uneven))
                }
            }
            all.append(spark)
        }
        let star = keep("star") {
            paintSprite(glow: half * 0.7, colour: 0xFFFF_FFFF, strength: 1, corners: 8) { k in
                let reach = k % 2 == 1 ? 0.1 : 0.96
                return (angle: Double(k) * Double.pi / 4, radius: half * reach)
            }
        }
        return all + [star]
    }

    private static func paintSprite(glow radius: Double, colour: UInt32, strength: Double, corners: Int, corner: (Int) -> (angle: Double, radius: Double)) -> UIImage {
        let format = UIGraphicsImageRendererFormat()
        format.scale = 1
        return UIGraphicsImageRenderer(size: CGSize(width: sprite, height: sprite), format: format).image { renderer in
            let g = renderer.cgContext
            let middle = CGPoint(x: sprite / 2, y: sprite / 2)
            let light = [cg(colour, alpha: strength), cg(colour, alpha: strength * 0.34), cg(colour, alpha: 0)] as CFArray
            if let gradient = CGGradient(colorsSpace: CGColorSpace(name: CGColorSpace.sRGB), colors: light, locations: [0, 0.4, 1]) {
                g.drawRadialGradient(gradient, startCenter: middle, startRadius: 0, endCenter: middle, endRadius: radius, options: [])
            }
            let points = (0 ..< corners).map { k -> CGPoint in
                let c = corner(k)
                return CGPoint(x: middle.x + cos(c.angle) * c.radius, y: middle.y + sin(c.angle) * c.radius)
            }
            g.setFillColor(CGColor(gray: 1, alpha: 1))
            g.addLines(between: points)
            g.closePath()
            g.fillPath()
        }
    }
}

/// The web's generator (cardFoil.ts), so a member's glitter is the same on both.
struct SeededRandom {
    private var h: UInt32

    init(_ seed: String) {
        let units = Array(seed.utf16)
        h = 1_779_033_703 ^ UInt32(units.count)
        for unit in units {
            h = (h ^ UInt32(unit)) &* 3_432_918_353
            h = (h << 13) | (h >> 19)
        }
    }

    mutating func next() -> Double {
        h = (h ^ (h >> 16)) &* 2_246_822_507
        h = (h ^ (h >> 13)) &* 3_266_489_909
        h ^= h >> 16
        return Double(h) / 4_294_967_296
    }
}
