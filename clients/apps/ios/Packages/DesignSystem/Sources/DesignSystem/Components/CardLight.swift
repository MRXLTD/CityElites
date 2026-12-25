import CoreMotion
import SwiftUI
import UIKit

/// The light on a member card (the web's cardLight.ts). It counts in turns:
/// after each whole turn every effect is back where it was, so the light has no
/// end to stop or jump at. It drifts by itself and follows the phone smoothly;
/// as on a real card, the light stays where it is in the room.
@MainActor
public final class CardLight {
    /// Holds every light at one place (`-screenshot.light 0.36`), for pictures.
    public static var fixed: Double?

    /// Where it begins, and rests for someone who wants no motion: a band across the card.
    static let rest = 0.36
    /// Degrees of tilt that move it once through its whole pattern.
    private static let turn = 45.0
    /// Turns a second it moves by itself: when nothing leads it, and while a hand does.
    private static let alone = 1 / 15.0
    private static let inHand = 1 / 80.0

    private var drift = CardLight.rest
    private var time = 0.0
    private var speed = CardLight.alone
    private var tilt = CGPoint.zero
    private var shown = CGPoint.zero
    private var last: Date?
    private let motion = CMMotionManager()

    func start() {
        guard motion.isDeviceMotionAvailable, !motion.isDeviceMotionActive else { return }
        motion.deviceMotionUpdateInterval = 1 / 60
        motion.startDeviceMotionUpdates()
    }

    func stop() {
        motion.stopDeviceMotionUpdates()
        last = nil
    }

    /// Where the light stands at this moment of the drawing.
    func place(at date: Date) -> CGPoint {
        // After a pause it goes on from where it was.
        let passed = last.map { date.timeIntervalSince($0) } ?? 0
        let seconds = min(0.05, max(0, passed))
        last = date
        var goal = Self.alone
        if let rate = motion.deviceMotion?.rotationRate {
            goal = Self.inHand
            follow(x: rate.x, y: rate.y, seconds: seconds)
        }
        time += seconds
        speed += (goal - speed) * Self.towards(0.8, seconds)
        drift += speed * seconds
        let by = Self.towards(0.07, seconds)
        shown.x += (tilt.x - shown.x) * by
        shown.y += (tilt.y - shown.y) * by
        return CGPoint(x: drift + shown.x, y: 0.12 * sin(time / 3) + shown.y)
    }

    private static func towards(_ settle: Double, _ seconds: Double) -> Double {
        1 - exp(-seconds / settle)
    }

    /// The phone's own axes, turned with the screen (My Card in landscape).
    private func follow(x: Double, y: Double, seconds: Double) {
        let right: Double
        let up: Double
        switch Self.orientation() {
        case .landscapeRight: (right, up) = (-y, x)
        case .landscapeLeft: (right, up) = (y, -x)
        case .portraitUpsideDown: (right, up) = (-x, -y)
        default: (right, up) = (x, y)
        }
        let turns = seconds * 180 / .pi / Self.turn
        tilt.x -= up * turns
        tilt.y -= right * turns
    }

    private static func orientation() -> UIInterfaceOrientation {
        let scene = UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }.first
        return scene?.effectiveGeometry.interfaceOrientation ?? .portrait
    }
}
