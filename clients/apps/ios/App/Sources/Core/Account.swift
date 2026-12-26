import Foundation

/// `GET /account`: everything Account settings edit.
struct AccountData: Decodable, Sendable {
    struct Social: Decodable, Sendable, Hashable {
        let platform: String
        let username: String
        let crawled: Bool
        /// Its bio held the member's code: the account is theirs.
        var proven: Bool? = nil
        /// How the last look at the bio went: checking, missing, not_found or unavailable.
        var proof: String? = nil

        var isTheirs: Bool { proven == true }
    }

    struct City: Decodable, Sendable, Hashable, Identifiable {
        let id: Int
        let name: String
        let country: String?

        var label: String { country.map { "\(name), \($0)" } ?? name }
    }

    struct Niche: Decodable, Sendable, Hashable, Identifiable {
        let id: Int
        let name: String
    }

    let user: Me
    let knownAs: String?
    let bio: String?
    let businessName: String?
    let contactName: String?
    let contactPhone: String?
    let socials: [Social]
    let platforms: [String]
    let cities: [City]
    let maxCities: Int
    let niches: [Niche]
    let nicheIds: [Int]
    let maxNiches: Int
    let pendingEmail: String?
    /// Cancel my card asks for the password when there is one, else an emailed code.
    var hasPassword: Bool? = nil
    /// A creator's number and birthday ("1996-04-12"): only our team sees them.
    var phone: String? = nil
    var bornOn: String? = nil
    /// What goes into a bio to show that the account is theirs.
    var proofCode: String? = nil
    var guestsSeeProfile: Bool? = nil
    /// The person's own name, for the team; none when the login is the brand's own account.
    var ownName: String? = nil

    /// We are looking at one of the bios right now.
    var isChecking: Bool { socials.contains { $0.proof == "checking" } }

    /// What the rows of handles hold, as the API takes it; an empty one is left out, and so removed.
    func socialItems(_ handles: [String: String]) -> [SocialsBody.Item] {
        platforms.compactMap { key in
            guard let handle = handles[key], !handle.isEmpty else { return nil }
            return SocialsBody.Item(platform: key, username: handle)
        }
    }
}

struct AccountPatch: Encodable, Sendable {
    var name: String?
    var knownAs: String?
    var businessName: String?
    var contactName: String?
    var contactPhone: String?
    var phone: String?
    var bornOn: String?
    var guestsSeeProfile: Bool?
    var ownName: String?
}

/// `GET /account/open-bookings`: to finish or cancel before pausing.
struct OpenBooking: Decodable, Sendable, Identifiable {
    let code: String
    let title: String
    let other: String
    let status: String
    let startsAt: String?
    let anyTime: Bool
    var id: String { code }
    var when: String? { startsAt.map { BookingText.slot($0, anyTime: anyTime) } }
}

struct OpenBookings: Decodable, Sendable { let data: [OpenBooking] }

struct SocialsBody: Encodable, Sendable {
    struct Item: Encodable, Sendable { let platform: String; let username: String }
    let socials: [Item]
}

struct IdsBody: Encodable, Sendable { let ids: [Int] }
struct EmailBody: Encodable, Sendable { let email: String }
struct CodeBody: Encodable, Sendable { let code: String }
struct CancelBody: Encodable, Sendable { let password: String?; let code: String?; let reason: String? }
struct PendingEmail: Decodable, Sendable { let pendingEmail: String }
struct CityResults: Decodable, Sendable { let data: [AccountData.City] }

/// The account API. Every change answers with the whole account, whose
/// `user` also refreshes the session.
@MainActor
enum AccountAPI {
    static func load(_ session: Session) async throws -> AccountData {
        guard let api = session.api, session.me != nil else { return Sample.account }
        return try await api.get("account")
    }

    static func update(_ patch: AccountPatch, _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.patch("account", patch) }
    }

    static func photo(_ jpeg: Data, _ session: Session) async throws -> AccountData {
        try await apply(session) {
            try await $0.upload("account/photo", fields: [:], file: .init(field: "photo", name: "photo.jpg", mime: "image/jpeg", data: jpeg))
        }
    }

    static func socials(_ items: [SocialsBody.Item], _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.put("account/socials", SocialsBody(socials: items)) }
    }

    /// Looks for the member's code in that account's bio. The answer says "checking"; `load` says how it went.
    static func prove(_ platform: String, _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.post("account/socials/\(platform)/proof", Empty()) }
    }

    /// A step of the first setup is right. After the last one the app opens.
    static func confirm(_ step: String, _ session: Session) async throws {
        struct Body: Encodable, Sendable { let step: String }
        let me: Me = try await server(session).post("me/setup", Body(step: step))
        session.update(me)
    }

    static func niches(_ ids: [Int], _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.put("account/niches", IdsBody(ids: ids)) }
    }

    static func cities(_ ids: [Int], _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.put("account/cities", IdsBody(ids: ids)) }
    }

    static func searchCities(_ q: String, _ session: Session) async throws -> [AccountData.City] {
        guard let api = session.api, session.me != nil else {
            return [AccountData.City(id: 1, name: "Rīga", country: "LV"), AccountData.City(id: 2, name: "Riyadh", country: "SA")]
        }
        let query = q.addingPercentEncoding(withAllowedCharacters: .urlQueryAllowed) ?? q
        let result: CityResults = try await api.get("account/cities/search?q=\(query)")
        return result.data
    }

    static func requestEmail(_ email: String, _ session: Session) async throws -> String {
        let api = try server(session)
        let result: PendingEmail = try await api.post("account/email", EmailBody(email: email))
        return result.pendingEmail
    }

    static func verifyEmail(_ code: String, _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.post("account/email/verify", CodeBody(code: code)) }
    }

    /// Cancel my card: the password, or a code from `auth/login-code`; an optional reason. The server removes the
    /// account. True when the login lives on, for another brand of theirs.
    static func cancelCard(password: String?, code: String?, reason: String, _ session: Session) async throws -> Bool {
        struct Gone: Decodable, Sendable { let signedIn: Bool? }
        let api = try server(session)
        let trimmed = reason.trimmingCharacters(in: .whitespacesAndNewlines)
        let gone: Gone = try await api.post("account/delete", CancelBody(password: password, code: code, reason: trimmed.isEmpty ? nil : trimmed))
        return gone.signedIn == true
    }

    static func openBookings(_ session: Session) async throws -> [OpenBooking] {
        let list: OpenBookings = try await server(session).get("account/open-bookings")
        return list.data
    }

    /// Pause membership: signed out everywhere; logging in again reactivates.
    static func pause(_ session: Session) async throws {
        let api = try server(session)
        _ = try await api.post("account/pause", Empty(), as: Empty.self)
    }

    /// The code that confirms Cancel my card for a member without a password.
    static func sendCode(_ session: Session) async throws {
        let api = try server(session)
        guard let email = session.me?.email else { return }
        _ = try await api.post("auth/login-code", LoginCodeRequest(email: email, appScheme: nil), as: Empty.self)
    }

    private static func apply(_ session: Session, _ call: (APIClient) async throws -> AccountData) async throws -> AccountData {
        let result = try await call(server(session))
        session.update(result.user)
        return result
    }

    static func server(_ session: Session) throws -> APIClient {
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: "This preview build has no server, so nothing can change.")
        }
        return api
    }
}
