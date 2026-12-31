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
        case offline(Trouble)
        case signedIn(Me)
    }

    /// Why no page can be shown, though somebody is signed in.
    enum Trouble: Equatable {
        /// This phone has no connection.
        case offline
        /// The server says it will be right back.
        case away
        /// Something else went wrong on our side.
        case broken

        init(_ error: Error) {
            guard let error = error as? APIError else { self = .broken; return }
            self = error.isOffline ? .offline : error.isSilence ? .away : .broken
        }
    }

    private(set) var state: State
    /// Counts the logins and the changes of brand: each one gets fresh pages (SessionGate).
    private(set) var logins = 0
    /// Whose pages are on the screen: still theirs while they fade out after Log out, when `me` is gone.
    private(set) var shown: Me?
    /// A refused login, shown on the login screen.
    var loginError: String?
    private(set) var isWorking = false
    /// The card number of a welcome email's link that opened the app, until `ActivateCardScreen` takes it.
    var activation: String?
    /// The page of the app that an email's link named ("/bookings/CXXXX"), until the tabs open it.
    var linked: String?

    @ObservationIgnored let api: APIClient?
    @ObservationIgnored let appearance: AppearanceStore

    init(appearance: AppearanceStore, baseURL: URL? = AppConfig.apiBaseURL) {
        self.appearance = appearance
        if let side = LaunchOptions.loading {
            let me: Me = side == "brand" ? Sample.brandMe : Sample.me
            api = APIClient(baseURL: URL(string: "https://example.invalid")!)
            state = side == "start" ? .starting : .signedIn(me)
            shown = side == "start" ? nil : me
        } else if let baseURL {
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

    /// The login and the pages on its film or in its look (Under review, the welcome, the first setup) are always
    /// dark, the clock and the keyboard with them. The other pages that stand alone follow the
    /// member's appearance (user decision 2026-12-30).
    var isInLoginLook: Bool {
        if let door = LaunchOptions.door { return ["welcome", "setup", "pending"].contains(door) }
        if state == .signedOut { return true }
        return me?.door == .welcome || me?.door == .setup || me?.door == .pending
    }

    /// On launch: a saved token signs straight in.
    /// Knocks while the server is silent, and shows "We’ll be right back" once our team has closed the club.
    private func listens(to api: APIClient) {
        Connection.shared.knock = { await api.knock() }
        Connection.shared.onClosed = { [weak self] in
            guard let self, self.me != nil else { return }
            self.state = .offline(.away)
        }
    }

    func restore() async {
        guard let api, LaunchOptions.loading == nil, state == .starting || isOffline else { return }
        guard api.tokens.read() != nil else {
            state = .signedOut
            return
        }
        listens(to: api)
        do {
            let me: Me = try await api.get("me")
            signIn(me)
        } catch let error as APIError where error.isUnauthenticated {
            api.tokens.clear()
            state = .signedOut
        } catch {
            state = .offline(Trouble(error))
        }
    }

    func logIn(email: String, password: String) async {
        await authenticate { api in
            try await api.post("auth/login", LoginRequest(email: Self.clean(email), password: password, deviceName: Self.deviceName))
        }
    }

    /// The email's step: whether they have a password to log in with. Whoever has none
    /// is sent the code at once (user decision 2026-12-31). Nil when it failed.
    func startLogin(email: String) async -> LoginStart? {
        await attempt { api in
            try await api.post("auth/start", LoginCodeRequest(email: Self.clean(email), appScheme: AppConfig.urlScheme))
        }
    }

    /// Emails a 6-digit code and a sign-in link that opens this app. Returns
    /// the seconds to wait before asking again, or nil when it failed.
    func requestCode(email: String) async -> Int? {
        guard let api else {
            loginError = tr("This build has no server.")
            return nil
        }
        isWorking = true
        loginError = nil
        defer { isWorking = false }
        do {
            let sent: LoginCodeSent = try await api.post("auth/login-code", LoginCodeRequest(email: Self.clean(email), appScheme: AppConfig.urlScheme))
            return sent.resendAfter ?? 30
        } catch {
            loginError = error.localizedDescription
            return nil
        }
    }

    /// The emailed code. False when it was wrong (the screen shakes).
    @discardableResult
    func logIn(email: String, code: String) async -> Bool {
        await authenticate { api in
            try await api.post("auth/login-code/verify", LoginCodeVerify(email: Self.clean(email), code: code, deviceName: Self.deviceName))
        }
    }

    // MARK: Forgot password

    /// Emails a 6-digit reset code (and a link to the website). Returns the
    /// seconds to wait before asking again, or nil when it failed.
    func requestResetCode(email: String) async -> Int? {
        struct Body: Encodable, Sendable { let email: String }
        return await attempt { api in
            let sent: LoginCodeSent = try await api.post("auth/forgot-password", Body(email: Self.clean(email)))
            return sent.resendAfter ?? 30
        }
    }

    /// Trades the code for the token that allows a new password; nil when wrong.
    func checkResetCode(email: String, code: String) async -> String? {
        struct Body: Encodable, Sendable { let email: String; let code: String }
        struct Reply: Decodable, Sendable { let token: String }
        return await attempt { api in
            let reply: Reply = try await api.post("auth/reset-password/code", Body(email: Self.clean(email), code: code))
            return reply.token
        }
    }

    /// Saves the new password and signs in with it.
    @discardableResult
    func resetPassword(email: String, token: String, password: String) async -> Bool {
        struct Body: Encodable, Sendable {
            let token: String
            let email: String
            let password: String
            let passwordConfirmation: String
            let deviceName: String
        }
        return await authenticate { api in
            try await api.post("auth/reset-password", Body(token: token, email: Self.clean(email), password: password, passwordConfirmation: password, deviceName: Self.deviceName))
        }
    }

    /// A signed-out request; its error shows on the page.
    private func attempt<T>(_ request: (APIClient) async throws -> T) async -> T? {
        guard let api else {
            loginError = tr("This build has no server.")
            return nil
        }
        isWorking = true
        loginError = nil
        defer { isWorking = false }
        do {
            return try await request(api)
        } catch {
            loginError = error.localizedDescription
            return nil
        }
    }

    /// Activate your card: the welcome email's address and card number sign a
    /// newly approved creator in, once. False when they do not match.
    @discardableResult
    func activate(cardNumber: String) async -> Bool {
        await authenticate { api in
            try await api.post("auth/activate", CardActivation(cardNumber: cardNumber.filter(\.isNumber), deviceName: Self.deviceName))
        }
    }

    /// The code that confirms the email address somebody asked to join with: their account is there, under review.
    @discardableResult
    func confirmJoin(email: String, code: String) async -> Bool {
        await authenticate { api in
            try await api.post("join/verify", LoginCodeVerify(email: Self.clean(email), code: code, deviceName: Self.deviceName))
        }
    }

    /// Links from our emails: the sign-in button `<scheme>://login/<token>`
    /// (only while signed out) and the welcome email's `<scheme>://activate/<card
    /// number>`, which leads through Activate your card straight into the first
    /// setup (user decision 2026-12-26). The scheme is the one this app is
    /// registered for: whoever installs it may have given it another bundle id.
    func open(_ url: URL) {
        guard let scheme = url.scheme?.lowercased(), AppConfig.urlSchemes.contains(scheme) else { return }
        // "Open in the app": the very page the email was about (user decision 2026-12-30).
        if url.host() == "open" {
            openPage(url)
            return
        }
        let value = url.lastPathComponent
        guard !value.isEmpty, value != "/" else { return }
        switch url.host() {
        case "login":
            guard me == nil else { return }
            Task {
                await authenticate { api in
                    try await api.post("auth/login-link", LoginLinkVerify(token: value, deviceName: Self.deviceName))
                }
            }
        case "activate":
            let digits = value.filter(\.isNumber)
            guard digits.count == 8 else { return }
            activation = digits
        default:
            return
        }
    }

    /// The button of an email leads to its page and logs whoever tapped it in (user decision
    /// 2026-12-31): it works once, and is not needed where somebody is logged in already. A
    /// spent one leaves them on the login, and the page opens after it.
    private func openPage(_ url: URL) {
        var link = URLComponents(url: url, resolvingAgainstBaseURL: false)
        let login = link?.queryItems?.first { $0.name == "login" }?.value
        let rest = link?.queryItems?.filter { $0.name != "login" } ?? []
        link?.queryItems = rest.isEmpty ? nil : rest
        linked = url.path() + (link?.percentEncodedQuery.map { "?\($0)" } ?? "")
        guard let login, let api, api.tokens.read() == nil else { return }
        Task {
            await authenticate { api in
                try await api.post("auth/login-link", LoginLinkVerify(token: login, deviceName: Self.deviceName))
            }
            loginError = nil
        }
    }

    /// Runs one sign-in request and keeps the token it returns.
    @discardableResult
    private func authenticate(_ request: (APIClient) async throws -> LoginResponse) async -> Bool {
        guard let api else {
            loginError = tr("This build has no server.")
            return false
        }
        isWorking = true
        loginError = nil
        defer { isWorking = false }
        do {
            let response = try await request(api)
            guard let token = response.token else {
                loginError = tr("Something went wrong. Please try again.")
                return false
            }
            LastAnswers.clear()
            api.tokens.save(token)
            // What comes next begins without the login's keyboard (user report 2026-12-31).
            UIApplication.shared.sendAction(#selector(UIResponder.resignFirstResponder), to: nil, from: nil, for: nil)
            signIn(response.user)
            return true
        } catch {
            loginError = error.localizedDescription
            return false
        }
    }

    private static func clean(_ email: String) -> String {
        email.trimmingCharacters(in: .whitespacesAndNewlines)
    }

    /// Revokes this device's token on the server, then forgets it here
    /// (even when the server cannot be reached).
    func logOut() async {
        guard let api else { return }
        isWorking = true
        defer { isWorking = false }
        _ = try? await api.post("auth/logout", Empty(), as: Empty.self)
        forget()
    }

    /// Any request answered 401 ends the session; one refused because they were
    /// suspended meanwhile brings the page that says so. What belongs to another
    /// of their brands changes over to it; out of a team, the next brand is shown.
    func handle(_ error: Error) {
        guard let error = error as? APIError else { return }
        if error.isUnauthenticated {
            forget()
        } else if error.code == "account_suspended", me?.door != .suspended {
            Task { await reloadMe() }
        } else if error.code == "brand_gone" {
            Task { await reloadMe() }
        } else if error.code == "other_brand", let brand = error.context?.brand {
            Task { if let me = try? await choose(brand) { update(me) } }
        }
    }

    /// Nobody is signed in here any more.
    private func forget() {
        api?.tokens.clear()
        LastAnswers.clear()
        WebDrawer.forget()
        ShownBrand.code = nil
        state = .signedOut
        Push.shared.signedOut()
    }

    // MARK: Several brands (user decision 2026-12-25)

    /// Their account as somebody of that brand; `update` then shows it. A paused one comes back.
    func choose(_ brand: String) async throws -> Me {
        struct Body: Encodable, Sendable { let brand: String }
        return try await server().post("me/brand", Body(brand: brand))
    }

    /// One more brand for this login; it sets itself up next.
    func open(brand name: String) async throws -> Me {
        struct Body: Encodable, Sendable { let businessName: String }
        return try await server().post("me/brands", Body(businessName: name))
    }

    /// Leaves the team of the brand shown. Whoever worked for nobody else has no login any more.
    func leaveTeam() async throws {
        struct Left: Decodable, Sendable { let signedIn: Bool }
        let left: Left = try await server().post("me/leave-team", Empty())
        await wentAway(staysIn: left.signedIn)
    }

    /// A brand is gone from this login: on with the next one, or out.
    func wentAway(staysIn: Bool) async {
        if staysIn {
            await reloadMe()
        } else {
            forget()
        }
    }

    private func server() throws -> APIClient {
        guard let api, me != nil else {
            throw APIError(status: 0, code: "preview", message: tr("This preview build has no server."))
        }
        return api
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

    /// The language they read, on every device of theirs (user decision 2026-12-30). The texts come first,
    /// so that the app changes over in one go.
    func speak(_ language: String) async {
        guard let api, me != nil else { return }
        do {
            let me: Me = try await api.patch("me/preferences", PreferencesPatch(language: language), as: Me.self)
            await Languages.fetch(language, api)
            update(me)
        } catch {
            handle(error)
        }
    }

    /// Discover's cards, kept with the account; seen at once, so nothing is said when it can't be saved.
    func saveDiscoverView(_ view: String) async {
        guard let api, me != nil else { return }
        if let me = try? await api.patch("me/preferences", PreferencesPatch(discoverView: view), as: Me.self) { update(me) }
    }

    /// After an account change: the server's copy of the account, without
    /// touching this device's appearance. Another brand has pages of its own.
    func update(_ me: Me) {
        guard self.me != nil else { return }
        show(me, afresh: me.brands?.first(where: \.current)?.code != ShownBrand.code)
    }

    private func show(_ me: Me, afresh: Bool) {
        if afresh { logins += 1 }
        ShownBrand.code = me.brands?.first(where: \.current)?.code
        shown = me
        state = .signedIn(me)
        // My Card opens without internet, also when it was never opened before.
        if afresh, !me.isBrand, let api {
            listens(to: api)
            Task { _ = try? await api.get("me/card", as: MemberCardData.self) }
        }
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
        show(me, afresh: true)
    }

    /// Names the token in the account's device list, e.g. "iPhone · App 0.1.0".
    private static var deviceName: String {
        "\(UIDevice.current.model) · \(AppConfig.displayName) \(AppConfig.version)"
    }
}
