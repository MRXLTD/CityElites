import DesignSystem
import Foundation

/// `GET /account`: everything Account settings edit.
struct AccountData: Decodable, Sendable {
    struct Social: Decodable, Sendable, Hashable {
        let platform: String
        let username: String
        let crawled: Bool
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

    struct Language: Decodable, Sendable, Hashable, Identifiable {
        let code: String
        let name: String
        var id: String { code }
    }

    /// One of up to five, the main one first; `frame`: which part of the whole picture is shown.
    struct Photo: Decodable, Sendable, Identifiable {
        let id: Int
        let main: Bool
        let imageUrl: String?
        let photoUrl: String?
        let frame: PhotoArea?
    }

    let user: Me
    var photos: [Photo]? = nil
    var maxPhotos: Int? = nil
    let knownAs: String?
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
    /// Every one there is, and theirs (creators; user decision 2026-12-30).
    var languages: [Language]? = nil
    var languageCodes: [String]? = nil
    var maxLanguages: Int? = nil
    let pendingEmail: String?
    /// Whether visitors who aren't logged in see the profile; nil from a server that doesn't ask yet.
    var guestsSeeProfile: Bool? = nil
    /// Cancel my card asks for the password when there is one, else an emailed code.
    var hasPassword: Bool? = nil
    /// They choose their username once, in the first setup (user decision 2026-12-26).
    var usernameOpen: Bool? = nil
    /// A creator's number and birthday ("1996-04-12"): only our team sees them.
    var phone: String? = nil
    var bornOn: String? = nil
    /// The person's own name, for the team; none when the login is the brand's own account.
    var ownName: String? = nil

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
    var ownName: String?
    var username: String?
    var guestsSeeProfile: Bool?
}

/// `GET /account/username`: how it would be written, and why they cannot have it.
struct UsernameAnswer: Decodable, Sendable { let username: String; let problem: String? }

/// `POST /account/socials/check`: which of them another member has already, and what to say.
struct TakenSocials: Decodable, Sendable {
    struct Problem: Decodable, Sendable { let platform: String; let message: String }
    let problems: [Problem]
}

/// `POST /account/contact/check`: one of the two, and what is wrong with it.
struct ContactCheck: Codable, Sendable {
    var email: String?
    var phone: String?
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
struct CodesBody: Encodable, Sendable { let codes: [String] }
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

    static func addPhoto(_ photo: FramedPhoto, _ session: Session) async throws -> AccountData {
        try await send(photo, to: "account/photos", session)
    }

    /// Another picture in its place, or another part of the same one.
    static func changePhoto(_ id: Int, _ photo: FramedPhoto, _ session: Session) async throws -> AccountData {
        try await send(photo, to: "account/photos/\(id)", session)
    }

    static func mainPhoto(_ id: Int, _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.post("account/photos/\(id)/main", Empty()) }
    }

    static func removePhoto(_ id: Int, _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.delete("account/photos/\(id)") }
    }

    /// Every photo in its new place; the first is the main one.
    static func orderPhotos(_ ids: [Int], _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.put("account/photos/order", IdsBody(ids: ids)) }
    }

    /// The whole picture, for Reframe.
    static func original(_ id: Int, _ session: Session) async throws -> Data {
        try await server(session).data(sitePath: "/api/v1/account/photos/\(id)/original")
    }

    private static func send(_ photo: FramedPhoto, to path: String, _ session: Session) async throws -> AccountData {
        var fields = ["frame[x]": "\(photo.area.x)", "frame[y]": "\(photo.area.y)", "frame[width]": "\(photo.area.width)", "frame[height]": "\(photo.area.height)"]
        if photo.isAgain { fields["reframed"] = "1" }
        let whole = photo.original.map { APIClient.FilePart(field: "original", name: "original.jpg", mime: "image/jpeg", data: $0) }
        return try await apply(session) {
            try await $0.upload(path, fields: fields, file: .init(field: "photo", name: "photo.jpg", mime: "image/jpeg", data: photo.jpeg), more: [whole].compactMap { $0 })
        }
    }

    static func socials(_ items: [SocialsBody.Item], _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.put("account/socials", SocialsBody(socials: items)) }
    }

    /// A step of the first setup is right. After the last one the app opens.
    static func confirm(_ step: String, _ session: Session) async throws {
        struct Body: Encodable, Sendable { let step: String }
        let me: Me = try await server(session).post("me/setup", Body(step: step))
        session.update(me)
    }

    /// The first step: a password of their own (user decision 2026-12-26).
    static func confirmPassword(_ password: String, _ session: Session) async throws {
        struct Body: Encodable, Sendable { let step = "password"; let password: String; let passwordConfirmation: String }
        let me: Me = try await server(session).post("me/setup", Body(password: password, passwordConfirmation: password))
        session.update(me)
    }

    static func niches(_ ids: [Int], _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.put("account/niches", IdsBody(ids: ids)) }
    }

    static func languages(_ codes: [String], _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.put("account/languages", CodesBody(codes: codes)) }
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

    /// Nil when they can have it, else why not.
    static func usernameProblem(_ username: String, _ session: Session) async throws -> String? {
        // A preview has no server to ask.
        guard let api = session.api else { return nil }
        let query = username.addingPercentEncoding(withAllowedCharacters: .alphanumerics) ?? username
        let answer: UsernameAnswer = try await api.get("account/username?q=\(query)")
        return answer.problem
    }

    static func takenSocials(_ items: [SocialsBody.Item], _ session: Session) async throws -> [String: String] {
        // A preview has no server to ask.
        guard let api = session.api, !items.isEmpty else { return [:] }
        let answer: TakenSocials = try await api.post("account/socials/check", SocialsBody(socials: items))
        return Dictionary(answer.problems.map { ($0.platform, $0.message) }, uniquingKeysWith: { first, _ in first })
    }

    static func takenContact(_ asked: ContactCheck, _ session: Session) async throws -> String? {
        // A preview has no server to ask.
        guard let api = session.api else { return nil }
        let answer: ContactCheck = try await api.post("account/contact/check", asked)
        return answer.email ?? answer.phone
    }

    static func requestEmail(_ email: String, _ session: Session) async throws -> String {
        let api = try server(session)
        let result: PendingEmail = try await api.post("account/email", EmailBody(email: email))
        return result.pendingEmail
    }

    static func verifyEmail(_ code: String, _ session: Session) async throws -> AccountData {
        try await apply(session) { try await $0.post("account/email/verify", CodeBody(code: code)) }
    }

    /// Cancel my card: the password, or a code from `account/confirm-code`; an optional reason. The server removes the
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

    /// What an emailed code confirms (the email says so).
    enum Confirms: String, Encodable, Sendable { case leave, password, handover }

    /// The code that confirms Cancel my card, or a new password, without the one they have.
    static func sendCode(_ what: Confirms, _ session: Session) async throws {
        struct Body: Encodable, Sendable { let `for`: Confirms }
        _ = try await server(session).post("account/confirm-code", Body(for: what), as: Empty.self)
    }

    private static func apply(_ session: Session, _ call: (APIClient) async throws -> AccountData) async throws -> AccountData {
        let result = try await call(server(session))
        session.update(result.user)
        return result
    }

    static func server(_ session: Session) throws -> APIClient {
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: tr("This preview build has no server, so nothing can change."))
        }
        return api
    }
}
