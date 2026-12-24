import UIKit

/// The app is upright everywhere except My Card, which turns with the phone
/// (as on the web: upright card upright, landscape card sideways).
/// Info.plist lists all three orientations; this decides which apply now.
@MainActor
enum Orientation {
    private(set) static var allowed: UIInterfaceOrientationMask = .portrait

    /// Lets the screen turn (My Card open).
    static func unlock() {
        set(.allButUpsideDown)
    }

    /// Back to upright (My Card closed), turning the screen back if needed.
    static func lockUpright() {
        set(.portrait)
    }

    /// For screenshots: turn the simulator's screen sideways.
    static func turnSideways() {
        for scene in scenes {
            scene.requestGeometryUpdate(.iOS(interfaceOrientations: .landscapeRight)) { @Sendable error in
                print("Orientation: could not turn sideways: \(error)")
            }
        }
    }

    private static func set(_ mask: UIInterfaceOrientationMask) {
        allowed = mask
        for scene in scenes {
            for window in scene.windows {
                var controller = window.rootViewController
                while let current = controller {
                    current.setNeedsUpdateOfSupportedInterfaceOrientations()
                    controller = current.presentedViewController
                }
            }
            if mask == .portrait {
                // `@Sendable`: iOS reports a request it could not answer in time on a
                // thread of its own, and a handler tied to the main one crashed the app.
                scene.requestGeometryUpdate(.iOS(interfaceOrientations: .portrait)) { @Sendable _ in }
            }
        }
    }

    private static var scenes: [UIWindowScene] {
        UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }
    }
}

/// Answers iOS's "which orientations now?" from `Orientation.allowed`.
final class AppDelegate: NSObject, UIApplicationDelegate {
    func application(_ application: UIApplication, supportedInterfaceOrientationsFor window: UIWindow?) -> UIInterfaceOrientationMask {
        Orientation.allowed
    }
}
