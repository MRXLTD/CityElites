import DesignSystem
import Foundation

/// `GET /account/sign-ins`: a browser or a phone the member is logged in on, this one first.
struct SignIn: Decodable, Sendable, Identifiable {
    let id: String
    /// `web` or `app`.
    let kind: String
    let name: String
    let ip: String?
    let lastActiveAt: String?
    let current: Bool
}

/// `GET /blocks`: somebody the member no longer sees, and who no longer sees them.
struct BlockedMember: Decodable, Sendable, Identifiable {
    let username: String
    let name: String
    let imageUrl: String?
    var id: String { username }
}

/// `PUT /account/password`: confirmed with the one they have, or with a code from their email.
struct PasswordBody: Encodable, Sendable {
    let currentPassword: String?
    let code: String?
    let password: String
    let passwordConfirmation: String
}

/// What a report is about.
enum ReportSubject: Sendable {
    case profile(username: String)
    case invitation(code: String)
    case conversation(code: String)
}

/// The web's reasons (en.ts `report.reasons`).
enum ReportReason: String, CaseIterable, Identifiable, Sendable {
    case fake, scam, abuse, explicit, misleading = "false", illegal, other

    var id: String { rawValue }

    var label: String {
        switch self {
        case .fake: return tr("Pretends to be someone else")
        case .scam: return tr("Scam or spam")
        case .abuse: return tr("Harassment or hate")
        case .explicit: return tr("Nudity or violence")
        case .misleading: return tr("False or misleading")
        case .illegal: return tr("Something illegal")
        case .other: return tr("Something else")
        }
    }
}

/// Our own legal pages, the same as on the site.
enum LegalPage: String, CaseIterable, Identifiable, Sendable {
    case terms, privacy

    var id: String { rawValue }
    var title: String { self == .terms ? tr("Terms of service") : tr("Privacy policy") }
}

/// `GET /pages/{page}` (Admin → Texts).
struct LegalText: Decodable, Sendable {
    struct Block: Decodable, Sendable {
        /// `heading`, `text` or `list`.
        let kind: String
        let text: String?
        let items: [String]?
    }

    /// The day it began to count: "2026-12-26".
    let version: String
    let blocks: [Block]

    /// "26.12.2026"
    var day: String { version.split(separator: "-").reversed().joined(separator: ".") }
}

/// Privacy & security, reports and blocks. A preview build shows samples.
@MainActor
enum TrustAPI {
    private struct List<Item: Decodable & Sendable>: Decodable, Sendable { let data: [Item] }

    static func signIns(_ session: Session) async throws -> [SignIn] {
        guard let api = session.api, session.me != nil else { return Sample.signIns }
        return try await api.get("account/sign-ins", as: List<SignIn>.self).data
    }

    /// Logs one of them out; without an id every other one.
    static func logOut(_ id: String?, _ session: Session) async throws -> [SignIn] {
        let path = id.map { "account/sign-ins/\($0)" } ?? "account/sign-ins"
        return try await AccountAPI.server(session).delete(path, as: List<SignIn>.self).data
    }

    static func save(_ password: PasswordBody, _ session: Session) async throws {
        _ = try await AccountAPI.server(session).put("account/password", password, as: Empty.self)
    }

    /// Where a download waits to be shared or saved.
    static var exports: URL { FileManager.default.temporaryDirectory.appending(path: "export", directoryHint: .isDirectory) }

    /// Everything we keep about the member as one ZIP, in a file of its own to share or save.
    static func export(_ session: Session) async throws -> URL {
        try await keep("api/v1/account/export", as: "data.zip", session)
    }

    /// A file of the server in the folder that is emptied again.
    static func keep(_ sitePath: String, as name: String, _ session: Session) async throws -> URL {
        let file = try await AccountAPI.server(session).file(sitePath: sitePath, timeout: 180)
        try FileManager.default.createDirectory(at: exports, withIntermediateDirectories: true)
        let target = exports.appending(path: file.name ?? name)
        try file.data.write(to: target, options: .atomic)
        return target
    }

    static func blocked(_ session: Session) async throws -> [BlockedMember] {
        guard let api = session.api, session.me != nil else { return Sample.blocked }
        return try await api.get("blocks", as: List<BlockedMember>.self).data
    }

    static func block(_ username: String, _ session: Session) async throws {
        struct Body: Encodable, Sendable { let username: String }
        _ = try await AccountAPI.server(session).post("blocks", Body(username: username), as: List<BlockedMember>.self)
    }

    static func unblock(_ username: String, _ session: Session) async throws -> [BlockedMember] {
        try await AccountAPI.server(session).delete("blocks/\(username)", as: List<BlockedMember>.self).data
    }

    /// Answers with the address our decision goes to.
    static func report(_ subject: ReportSubject, reason: ReportReason, details: String, _ session: Session) async throws -> String {
        struct Body: Encodable, Sendable {
            let subject: String
            let username: String?
            let code: String?
            let reason: String
            let details: String?
        }
        struct Reply: Decodable, Sendable { let email: String }
        let about: (kind: String, username: String?, code: String?)
        switch subject {
        case .profile(let username): about = ("profile", username, nil)
        case .invitation(let code): about = ("invitation", nil, code)
        case .conversation(let code): about = ("conversation", nil, code)
        }
        let words = details.trimmingCharacters(in: .whitespacesAndNewlines)
        let body = Body(subject: about.kind, username: about.username, code: about.code, reason: reason.rawValue, details: words.isEmpty ? nil : words)
        let reply: Reply = try await AccountAPI.server(session).post("reports", body)
        return reply.email
    }

    /// For everyone, logged in or not.
    static func text(_ page: LegalPage, _ session: Session) async throws -> LegalText {
        guard let api = session.api else { return Sample.legal }
        return try await api.get("pages/\(page.rawValue)")
    }
}

extension Sample {
    static var signIns: [SignIn] {
        func ago(_ hours: Int) -> String { Date().addingTimeInterval(Double(-hours * 3600)).formatted(.iso8601) }
        return [
            SignIn(id: "app-1", kind: "app", name: "iPhone · \(AppConfig.displayName)", ip: nil, lastActiveAt: ago(0), current: true),
            SignIn(id: "web-1", kind: "web", name: "Safari on Mac", ip: "81.198.24.7", lastActiveAt: ago(3), current: false),
        ]
    }

    static var blocked: [BlockedMember] {
        [BlockedMember(username: "old-town-wine-room", name: "Old Town Wine Room", imageUrl: nil)]
    }

    static var legal: LegalText {
        LegalText(version: "2026-12-26", blocks: [
            .init(kind: "text", text: "These terms are between you and us. They say what you can expect from us, and what we expect from you.", items: nil),
            .init(kind: "heading", text: "Who can join", items: nil),
            .init(kind: "text", text: "Members are **18 or older**. An account belongs to one person, or to one brand.", items: nil),
            .init(kind: "list", text: nil, items: ["What you tell us about yourself is true.", "You keep your login to yourself.", "The accounts you add are your own."]),
            .init(kind: "heading", text: "Bookings", items: nil),
            .init(kind: "text", text: "A booking is an agreement between a brand and a creator. We are not a party to it.", items: nil),
        ])
    }
}
