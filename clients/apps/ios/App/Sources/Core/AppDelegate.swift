import UIKit
import UserNotifications

/// What iOS only tells an app delegate: which way the screen may turn, this
/// phone's push token, and a notice that came or was tapped.
final class AppDelegate: NSObject, UIApplicationDelegate, UNUserNotificationCenterDelegate {
    func application(_ application: UIApplication, didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]? = nil) -> Bool {
        // Before the launch is over, or the tap that opened the app is lost.
        UNUserNotificationCenter.current().delegate = self
        ErrorReports.shared.start()
        return true
    }

    /// Answered from `Orientation.allowed`.
    func application(_ application: UIApplication, supportedInterfaceOrientationsFor window: UIWindow?) -> UIInterfaceOrientationMask {
        Orientation.allowed
    }

    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        Push.shared.received(deviceToken)
    }

    func application(_ application: UIApplication, didFailToRegisterForRemoteNotificationsWithError error: any Error) {
        Push.shared.refused()
    }

    // `nonisolated`, and answered at once on the thread iOS calls on: the
    // `async` forms answer on another one, and the app crashes at a tap.
    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse, withCompletionHandler completionHandler: @escaping () -> Void) {
        let sent = response.notification.request.content.userInfo
        let tapped = Push.Tapped(url: sent["url"] as? String ?? "/inbox?tab=updates", brand: sent["brand"] as? String)
        Task { @MainActor in Push.shared.opening = tapped }
        completionHandler()
    }

    /// The app is open: a banner without a sound (the Inbox has its own chime),
    /// and none at all for the conversation on the screen.
    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, willPresent notification: UNNotification, withCompletionHandler completionHandler: @escaping (UNNotificationPresentationOptions) -> Void) {
        let thread = notification.request.content.threadIdentifier
        let isOpen = Push.openThread.withLock { open in open.map { thread.hasSuffix("/\($0)") } ?? false }
        Task { @MainActor in Push.shared.arrived() }
        completionHandler(isOpen ? [] : [.banner, .list])
    }
}
