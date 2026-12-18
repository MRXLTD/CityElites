import DesignSystem
import Observation
import UIKit

/// Who is signed in. Without a server (a build with no API_BASE_URL) the app
/// runs as a preview on sample data and never asks to log in.
@MainActor
@Observable
final class Session {
    enum State: Equatable {
        /// No server configured: sample data only.
        case preview
        /// Checking a saved token.
        case starting
        case signedOut
        /// The token is good but the server cannot be reached right now.
        case offline(String)
        case signedIn(Me)
    }

    private(set) var state: State
    /// A refused login, shown on the login screen.
    var loginError: String?
    private(set) var isWorking = false

    @ObservationIgnored let api: APIClient?
    @ObservationIgnored private let appearance: AppearanceStore

    init(appearance: AppearanceStore, baseURL: URL? = AppConfig.apiBaseURL) {
        self.appearance = appearance
        if let baseURL {
            api = APIClient(baseURL: baseURL)
            state = LaunchOptions.showsLogin ? .signedOut : .starting
        } else {
            api = nil
            state = LaunchOptions.showsLogin ? .signedOut : .preview
        }
    }

    var me: Me? {
        if case let .signedIn(me) = state { return me }
        return nil
    }

    /// On launch: a saved token signs straight in.
    func restore() async {
        guard let api, state == .starting || isOffline else { return }
        guard api.tokens.read() != nil else {
            state = .signedOut
            return
        }
        do {
            let me: Me = try await api.get("me")
            signIn(me)
        } catch let error as APIError where error.isUnauthenticated {
            api.tokens.clear()
            state = .signedOut
        } catch {
            state = .offline((error as? APIError)?.message ?? error.localizedDescription)
        }
    }

    func logIn(email: String, password: String) async {
        guard let api else {
            loginError = "This build has no server."
            return
        }
        isWorking = true
        loginError = nil
        defer { isWorking = false }
        do {
            let body = LoginRequest(email: email.trimmingCharacters(in: .whitespacesAndNewlines), password: password, deviceName: Self.deviceName)
            let response: LoginResponse = try await api.post("auth/login", body)
            guard let token = response.token else {
                loginError = "Something went wrong. Please try again."
                return
            }
            api.tokens.save(token)
            signIn(response.user)
        } catch {
            loginError = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    /// Revokes this device's token on the server, then forgets it here
    /// (even when the server cannot be reached).
    func logOut() async {
        guard let api else { return }
        isWorking = true
        defer { isWorking = false }
        _ = try? await api.post("auth/logout", Empty(), as: Empty.self)
        api.tokens.clear()
        state = .signedOut
    }

    /// Any request answered 401 ends the session.
    func handle(_ error: Error) {
        if let error = error as? APIError, error.isUnauthenticated {
            api?.tokens.clear()
            state = .signedOut
        }
    }

    /// Saves App Settings to the account, as the web does.
    func saveAppearance() async {
        guard let api, me != nil else { return }
        let patch = PreferencesPatch(themeMode: appearance.mode.rawValue, accentColor: appearance.accentName)
        do {
            _ = try await api.patch("me/preferences", patch, as: Empty.self)
        } catch {
            handle(error)
        }
    }

    /// After an account change: the server's copy of the account, without
    /// touching this device's appearance.
    func update(_ me: Me) {
        guard self.me != nil else { return }
        state = .signedIn(me)
    }

    /// Fetches the account again (after card or preference changes).
    func reloadMe() async {
        guard let api, self.me != nil else { return }
        do {
            let me: Me = try await api.get("me")
            update(me)
        } catch {
            handle(error)
        }
    }

    private var isOffline: Bool {
        if case .offline = state { return true }
        return false
    }

    /// The account's appearance wins over the device's, as on the web after login.
    private func signIn(_ me: Me) {
        if let mode = AppearanceMode(rawValue: me.themeMode) {
            appearance.mode = mode
        }
        if Tokens.accents.contains(where: { $0.name == me.accentColor }) {
            appearance.accentName = me.accentColor
        }
        state = .signedIn(me)
    }

    /// Names the token in the account's device list, e.g. "iPhone · App 0.1.0".
    private static var deviceName: String {
        "\(UIDevice.current.model) · \(AppConfig.displayName) \(AppConfig.version)"
    }
}
