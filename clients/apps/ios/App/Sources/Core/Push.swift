import Foundation
import Observation
import os
import UIKit
import UserNotifications

/// Push on this iPhone (App settings, and the card on Home and the Desk).
/// Two things outside the app decide whether it can work at all: the server
/// needs Apple's key (`Me.iphonePush`), and the app a signature that allows
/// push. One installed by hand with a free Apple ID has none: iOS refuses it.
@MainActor
@Observable
final class Push {
    enum Status: Equatable {
        case checking
        /// The server has no key from Apple yet.
        case notYet
        /// iOS has not asked the member yet.
        case unasked
        /// Switched off here, though iOS would allow it.
        case off
        /// Refused in the iPhone's own Settings.
        case denied
        case on
        /// This build may not receive push.
        case refused
    }

    /// A tapped notice: its page, and which of their brands it is about.
    struct Tapped: Equatable, Sendable {
        let url: String
        var brand: String? = nil
    }

    static let shared = Push()

    private(set) var status = Status.checking
    /// The page a tapped notice is about, until the tabs have opened it.
    var opening: Tapped?
    /// Counts the notices that came while the app was open: the Inbox looks again at once.
    private(set) var arrivals = 0

    /// The conversation on the screen: its own messages need no banner.
    nonisolated static let openThread = OSAllocatedUnfairLock<String?>(initialState: nil)

    @ObservationIgnored private weak var session: Session?
    @ObservationIgnored private var token: String?
    private static let offKey = "push.off"

    /// After a login and whenever the app comes to the front: the token can
    /// change, and so can the switch in the iPhone's Settings.
    func refresh(_ session: Session) async {
        self.session = session
        guard session.api != nil, let me = session.me, me.approved else { return }
        guard me.iphonePush == true else {
            status = .notYet
            return
        }
        switch await Self.permission() {
        case .notDetermined:
            status = .unasked
        case .denied:
            status = .denied
        default:
            if UserDefaults.standard.bool(forKey: Self.offKey) {
                status = .off
            } else {
                UIApplication.shared.registerForRemoteNotifications()
            }
        }
    }

    /// The member's switch. iOS asks once; after a No only its own Settings can change that.
    func turn(on: Bool) async {
        UserDefaults.standard.set(!on, forKey: Self.offKey)
        if on {
            guard await Self.askPermission() else {
                status = .denied
                return
            }
            status = .checking
            UIApplication.shared.registerForRemoteNotifications()
        } else {
            status = .off
            if let token, let api = session?.api {
                _ = try? await api.delete("me/devices/\(token)", as: Empty.self)
            }
            UIApplication.shared.unregisterForRemoteNotifications()
        }
    }

    /// Apple's token for this phone, by way of the app delegate.
    func received(_ data: Data) {
        let token = data.map { String(format: "%02x", $0) }.joined()
        self.token = token
        status = .on
        guard let api = session?.api else { return }
        let phone = Phone(token: token, sandbox: Self.isDevelopmentBuild, appVersion: AppConfig.version)
        Task { _ = try? await api.post("me/devices", phone, as: Empty.self) }
    }

    func refused() {
        status = .refused
    }

    /// A notice came while the app was open.
    func arrived() {
        arrivals += 1
    }

    /// The number on the app's icon: what the Inbox counts.
    func showBadge(_ count: Int) {
        guard status == .on else { return }
        Task { await Self.setBadge(count) }
    }

    /// The server forgets this phone with the login; nothing of it stays here either.
    func signedOut() {
        opening = nil
        status = .checking
        token = nil
        UIApplication.shared.unregisterForRemoteNotifications()
        Task { await Self.setBadge(0) }
    }

    private struct Phone: Encodable, Sendable {
        let token: String
        let sandbox: Bool
        let appVersion: String
    }

    // Off the main actor from start to end: iOS's own objects are not made to be handed over.
    private nonisolated static func permission() async -> UNAuthorizationStatus {
        await UNUserNotificationCenter.current().notificationSettings().authorizationStatus
    }

    private nonisolated static func askPermission() async -> Bool {
        (try? await UNUserNotificationCenter.current().requestAuthorization(options: [.alert, .sound, .badge])) ?? false
    }

    private nonisolated static func setBadge(_ count: Int) async {
        try? await UNUserNotificationCenter.current().setBadgeCount(count)
    }

    /// A build signed for development gets its notices from Apple's test server.
    private static let isDevelopmentBuild: Bool = {
        #if targetEnvironment(simulator)
        return true
        #else
        guard let url = Bundle.main.url(forResource: "embedded", withExtension: "mobileprovision"),
              let data = try? Data(contentsOf: url),
              let text = String(data: data, encoding: .isoLatin1) else { return false }
        let development = "<key>aps-environment</key>\\s*<string>development</string>"
        return text.range(of: development, options: .regularExpression) != nil
        #endif
    }()
}
