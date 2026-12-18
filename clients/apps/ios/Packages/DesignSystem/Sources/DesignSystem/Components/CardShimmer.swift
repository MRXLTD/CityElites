import CoreMotion
import SwiftUI

/// How the phone is held, as light on the member card (the web's useTiltLight):
/// x and y run from -1 to 1. Without a motion sensor (the simulator) the light
/// sweeps by itself, as the web's animation does.
@MainActor
@Observable
final class CardTilt {
    private(set) var x: Double = 0
    private(set) var y: Double = 0
    private(set) var live = false
    @ObservationIgnored private let motion = CMMotionManager()

    func start() {
        guard motion.isDeviceMotionAvailable, !motion.isDeviceMotionActive else { return }
        motion.deviceMotionUpdateInterval = 1 / 30
        motion.startDeviceMotionUpdates(to: .main) { [weak self] data, _ in
            guard let gravity = data?.gravity else { return }
            MainActor.assumeIsolated {
                guard let self else { return }
                self.live = true
                // Gravity x is the left-right lean; y is forward-back around a
                // natural reading angle (phone tipped ~40° towards the face).
                self.x = max(-1, min(1, gravity.x * 1.6))
                self.y = max(-1, min(1, (gravity.y + 0.65) * 2))
            }
        }
    }

    func stop() {
        motion.stopDeviceMotionUpdates()
    }
}

/// The light over the member card: sheen (a white band), holo (a rainbow band
/// whose hue turns with the tilt), glitter (seeded sparkles that catch the
/// light) or matte (none). Draw it over the card, clipped to the card's shape.
public struct CardShimmer: View {
    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    @State private var tilt = CardTilt()
    private let style: String

    public init(_ style: String) {
        self.style = style
    }

    public var body: some View {
        Group {
            if style == "matte" {
                Color.clear
            } else if tilt.live || reduceMotion {
                layer(x: reduceMotion ? -0.3 : tilt.x, y: reduceMotion ? 0 : tilt.y)
            } else {
                TimelineView(.animation) { context in
                    let t = context.date.timeIntervalSinceReferenceDate
                    layer(x: Self.sweep(t, period: style == "holo" ? 7 : 5.5), y: sin(t / 3) * 0.3)
                }
            }
        }
        .allowsHitTesting(false)
        .accessibilityHidden(true)
        .onAppear { if !reduceMotion { tilt.start() } }
        .onDisappear { tilt.stop() }
    }

    /// The web's keyframes: rest, glide across, rest (-1 … 1).
    private static func sweep(_ t: Double, period: Double) -> Double {
        let p = t.truncatingRemainder(dividingBy: period) / period
        switch p {
        case ..<0.15: return -1
        case ..<0.65:
            let k = (p - 0.15) / 0.5
            return -1 + 2 * (k * k * (3 - 2 * k))
        default: return 1
        }
    }

    @ViewBuilder
    private func layer(x: Double, y: Double) -> some View {
        GeometryReader { geo in
            let size = geo.size
            switch style {
            case "glitter":
                Glitter(lightX: x, lightY: y)
            case "holo":
                band(Self.holo, size: size, x: x, y: y)
                    .hueRotation(.degrees(x * 70 + y * 50))
            default:
                band(Self.sheen, size: size, x: x, y: y)
            }
        }
    }

    /// A diagonal band of light, wider than the card, moved by the tilt.
    private func band(_ stops: [Gradient.Stop], size: CGSize, x: Double, y: Double) -> some View {
        LinearGradient(stops: stops, startPoint: UnitPoint(x: 0, y: 0.38), endPoint: UnitPoint(x: 1, y: 0.62))
            .frame(width: size.width * 1.6, height: size.height * 1.8)
            .offset(x: -size.width * 0.3 + x * size.width * 0.55, y: -size.height * 0.4 + y * size.height * 0.25)
    }

    private static let sheen: [Gradient.Stop] = [
        .init(color: .clear, location: 0.38),
        .init(color: .white.opacity(0.7), location: 0.5),
        .init(color: .clear, location: 0.62),
    ]

    private static let holo: [Gradient.Stop] = [
        .init(color: .clear, location: 0.22),
        .init(color: Color(hue: 320 / 360, saturation: 1, brightness: 1).opacity(0.5), location: 0.36),
        .init(color: Color(hue: 48 / 360, saturation: 1, brightness: 1).opacity(0.5), location: 0.44),
        .init(color: Color(hue: 150 / 360, saturation: 1, brightness: 1).opacity(0.5), location: 0.52),
        .init(color: Color(hue: 205 / 360, saturation: 1, brightness: 1).opacity(0.5), location: 0.6),
        .init(color: Color(hue: 270 / 360, saturation: 1, brightness: 1).opacity(0.45), location: 0.68),
        .init(color: .clear, location: 0.8),
    ]
}

/// 140 sparkles at seeded spots (the same on every launch), each brightest
/// when the light falls on it.
private struct Glitter: View {
    let lightX: Double
    let lightY: Double

    private static let glints: [(x: Double, y: Double, r: Double)] = {
        var seed: UInt64 = 0x9E37_79B9
        func next() -> Double {
            seed = seed &* 6_364_136_223_846_793_005 &+ 1_442_695_040_888_963_407
            return Double(seed >> 11) / Double(1 << 53)
        }
        return (0 ..< 140).map { _ in (next(), next(), 0.6 + next() * 1.4) }
    }()

    var body: some View {
        Canvas { context, size in
            let lx = (lightX + 1) / 2
            let ly = (lightY + 1) / 2
            for glint in Self.glints {
                let distance = hypot(glint.x - lx, (glint.y - ly) * 0.8)
                let lit = max(0.08, 1 - distance * 2.4)
                let rect = CGRect(x: glint.x * size.width - glint.r, y: glint.y * size.height - glint.r, width: glint.r * 2, height: glint.r * 2)
                context.fill(Path(ellipseIn: rect), with: .color(.white.opacity(lit)))
            }
        }
    }
}
