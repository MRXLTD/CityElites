import CoreMotion
import SwiftUI
import UIKit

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
            guard let g = data?.gravity else { return }
            MainActor.assumeIsolated {
                guard let self else { return }
                self.live = true
                // Gravity in the screen's axes, so a turned phone (My Card in
                // landscape) leans the light the way the card is drawn.
                let screen: (x: Double, y: Double)
                switch Self.orientation() {
                case .landscapeRight: screen = (g.y, -g.x)
                case .landscapeLeft: screen = (-g.y, g.x)
                case .portraitUpsideDown: screen = (-g.x, -g.y)
                default: screen = (g.x, g.y)
                }
                // x is the left-right lean; y is forward-back around a natural
                // reading angle (phone tipped ~40° towards the face).
                self.x = max(-1, min(1, screen.x * 1.6))
                self.y = max(-1, min(1, (screen.y + 0.65) * 2))
            }
        }
    }

    private static func orientation() -> UIInterfaceOrientation {
        let scene = UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }.first
        return scene?.effectiveGeometry.interfaceOrientation ?? .portrait
    }

    func stop() {
        motion.stopDeviceMotionUpdates()
    }
}

/// The light over the member card (reworked 2026-12-19, user decisions):
/// sheen (a soft band of light, milder on dark cards), holo (a fine foil of
/// pale rainbow lines that shift with the tilt), glitter (dense, fine flecks,
/// each catching the light at its own angle, visible on light cards too) or
/// matte (none). Draw it over the card, clipped to the card's shape.
public struct CardShimmer: View {
    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    @State private var tilt = CardTilt()
    private let style: String
    private let onDark: Bool

    public init(_ style: String, onDark: Bool = false) {
        self.style = style
        self.onDark = onDark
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
                Glitter(lightX: x, lightY: y, onDark: onDark)
            case "holo":
                Holo(x: x, y: y, size: size, onDark: onDark)
            default:
                band(size: size, x: x, y: y)
                    .opacity(onDark ? 0.22 : 0.5)
                    .blendMode(onDark ? .screen : .softLight)
            }
        }
    }

    /// A wide, soft diagonal band of light, moved by the tilt.
    private func band(size: CGSize, x: Double, y: Double) -> some View {
        LinearGradient(stops: [
            .init(color: .clear, location: 0.3),
            .init(color: .white.opacity(0.55), location: 0.45),
            .init(color: .white, location: 0.5),
            .init(color: .white.opacity(0.55), location: 0.55),
            .init(color: .clear, location: 0.7),
        ], startPoint: UnitPoint(x: 0, y: 0.38), endPoint: UnitPoint(x: 1, y: 0.62))
            .frame(width: size.width * 1.6, height: size.height * 1.8)
            .offset(x: -size.width * 0.3 + x * size.width * 0.55, y: -size.height * 0.4 + y * size.height * 0.25)
    }
}

/// Holographic foil: thin diagonal lines of pale colour that slide and change
/// hue with the tilt, strongest where the light falls.
private struct Holo: View {
    let x: Double
    let y: Double
    let size: CGSize
    let onDark: Bool

    var body: some View {
        let hues: [Double] = [0, 0.08, 0.16, 0.33, 0.5, 0.6, 0.75, 0.88, 1]
        let shift = (x * 0.35 + y * 0.25)
        let stops = (0 ..< 36).map { i -> Gradient.Stop in
            let h = hues[i % hues.count] + shift
            let hue = h - floor(h)
            return .init(color: Color(hue: hue, saturation: 0.45, brightness: 1), location: Double(i) / 35)
        }
        ZStack {
            LinearGradient(stops: stops, startPoint: UnitPoint(x: 0.1 + x * 0.1, y: 0), endPoint: UnitPoint(x: 0.9 + x * 0.1, y: 1))
            // A soft spot of light that follows the tilt.
            RadialGradient(colors: [.white.opacity(0.5), .clear], center: UnitPoint(x: 0.5 + x * 0.45, y: 0.5 + y * 0.4), startRadius: 0, endRadius: max(size.width, size.height) * 0.55)
        }
        .mask {
            RadialGradient(colors: [.white, .white.opacity(0.25)], center: UnitPoint(x: 0.5 + x * 0.45, y: 0.5 + y * 0.4), startRadius: 0, endRadius: max(size.width, size.height) * 0.8)
        }
        .opacity(onDark ? 0.18 : 0.38)
        .blendMode(onDark ? .screen : .overlay)
    }
}

/// Fine glitter: 1,800 flecks at seeded spots (the same on every launch), each
/// a tiny facet that flashes when the tilt reaches its own angle. On light
/// cards the flecks show as faint grey grains with coloured flashes.
private struct Glitter: View {
    let lightX: Double
    let lightY: Double
    let onDark: Bool

    private static let flecks: [(x: Double, y: Double, r: Double, fx: Double, fy: Double, hue: Double)] = {
        var seed: UInt64 = 0x9E37_79B9
        func next() -> Double {
            seed = seed &* 6_364_136_223_846_793_005 &+ 1_442_695_040_888_963_407
            return Double(seed >> 11) / Double(1 << 53)
        }
        return (0 ..< 1800).map { _ in (next(), next(), 0.35 + next() * 0.55, next() * 2 - 1, next() * 2 - 1, next()) }
    }()

    var body: some View {
        Canvas { context, size in
            for f in Self.flecks {
                // How square the light is on this fleck's facet, plus a little
                // from the general direction of the light.
                let facet = max(0, 1 - hypot(f.fx - lightX, f.fy - lightY) * 2.2)
                let near = max(0, 1 - hypot(f.x - (lightX + 1) / 2, f.y - (lightY + 1) / 2) * 1.6)
                let flash = facet * facet * (0.55 + 0.45 * near)
                let rect = CGRect(x: f.x * size.width - f.r, y: f.y * size.height - f.r, width: f.r * 2, height: f.r * 2)
                if onDark {
                    context.fill(Path(rect), with: .color(.white.opacity(0.05 + flash * 0.9)))
                } else {
                    context.fill(Path(rect), with: .color(.black.opacity(0.08)))
                    if flash > 0.05 {
                        context.fill(Path(rect.insetBy(dx: -0.3, dy: -0.3)), with: .color(Color(hue: f.hue, saturation: 0.55, brightness: 0.85).opacity(flash)))
                    }
                }
            }
        }
    }
}
