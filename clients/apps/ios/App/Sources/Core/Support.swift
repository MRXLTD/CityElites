import DesignSystem
import Foundation

/// One of the member's conversations with our team (`GET /support/tickets`).
struct SupportTicketRow: Decodable, Sendable, Identifiable {
    let code: String
    /// What it is about, as chosen when it began.
    var topic: String? = nil
    let subject: String
    let open: Bool
    /// `you` or `support`; nil while open.
    let closedBy: String?
    let closedAt: String?
    let lastMessage: String?
    let lastFromSupport: Bool
    let lastAt: String
    let unread: Int

    var id: String { code }
}

struct SupportTicketList: Decodable, Sendable {
    struct Topic: Decodable, Sendable, Identifiable, Hashable {
        let key: String
        let label: String
        var id: String { key }
    }

    let data: [SupportTicketRow]
    /// What a new one can be about.
    var topics: [Topic]? = nil
}

/// A Support message: a chat message plus who wrote it (`staff` = the team).
struct SupportMessage: Decodable, Sendable, Identifiable, Equatable {
    let id: Int
    let mine: Bool
    let staff: Bool
    let body: String?
    let photoUrl: String?
    let file: ThreadMessage.File?
    let createdAt: String

    /// Something for a coloured bubble; a picture is a bubble itself.
    var hasWords: Bool { !(body ?? "").isEmpty || file != nil }
}

/// `GET /support/tickets/{code}`: the conversation (or what came `after` an id).
struct SupportThread: Decodable, Sendable {
    let code: String
    let subject: String
    let open: Bool
    let closedBy: String?
    let closedAt: String?
    let createdAt: String
    let messages: [SupportMessage]
    let staffReadUpTo: Int
}

/// The web's words (en.ts `support.*`).
enum SupportText {
    /// Creators write to Member support, brands to Support (user decision 2026-12-25).
    static func team(_ me: Me?) -> String { me?.isBrand == true ? tr("Support") : tr("Member support") }

    /// Who answers, for creators and brands alike (user decision 2026-12-26).
    static var name: String { tr("Member Support") }

    static func closed(by: String?, at: String?) -> String {
        let day = at.map { BookingText.day($0) } ?? ""
        let who = by == "support" ? tr("Our team closed") : tr("You closed")
        return tr("\(who) this request on \(day). Start a new request for anything else.")
    }
}

/// Support calls. Without a server (a preview build) they use sample data.
@MainActor
enum SupportAPI {
    private static var previewOnly: APIError {
        APIError(status: 0, code: "preview", message: tr("This preview build has no server, so nothing can be sent."))
    }

    static func list(_ session: Session) async throws -> SupportTicketList {
        guard let api = session.api, session.me != nil else { return Sample.supportTickets }
        return try await api.get("support/tickets")
    }

    static func thread(_ code: String, after: Int, session: Session) async throws -> SupportThread {
        guard let api = session.api, session.me != nil else {
            guard let thread = Sample.supportThread(code) else {
                throw APIError(status: 404, code: "not_found", message: tr("This is no longer available."))
            }
            return thread
        }
        return try await api.get("support/tickets/\(code)?after=\(after)")
    }

    /// Opens a request with its first message (and optionally a photo or file).
    static func open(topic: String, text: String, file: APIClient.FilePart?, session: Session) async throws -> SupportThread {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.upload("support/tickets", fields: ["topic": topic, "body": text], file: file)
    }

    static func reply(_ code: String, text: String, file: APIClient.FilePart?, session: Session) async throws -> SupportMessage {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.upload("support/tickets/\(code)/messages", fields: text.isEmpty ? [:] : ["body": text], file: file)
    }

    /// From a page without an Inbox (shut out, or not set up yet). The answer comes by email.
    static func sendWithoutInbox(_ text: String, session: Session) async throws {
        struct Body: Encodable, Sendable { let message: String }
        guard let api = session.api, session.me != nil else { throw previewOnly }
        _ = try await api.post("support/suspended", Body(message: text), as: Empty.self)
    }

    static func close(_ code: String, session: Session) async throws -> SupportThread {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.post("support/tickets/\(code)/close", Empty())
    }
}

extension Sample {
    static var supportTickets: SupportTicketList {
        let now = Date()
        func ago(_ minutes: Int) -> String { now.addingTimeInterval(Double(-minutes * 60)).formatted(.iso8601) }
        let json = """
        {"data": [
         {"code": "TCARD", "topic": "My card", "subject": "My card does not open", "open": true, "closed_by": null, "closed_at": null,
          "last_message": "Please update the app and open it again.", "last_from_support": true, "last_at": "\(ago(12))", "unread": 1},
         {"code": "TCITY", "topic": "My profile", "subject": "How do I change my home city?", "open": false, "closed_by": "support", "closed_at": "\(ago(60 * 24 * 3))",
          "last_message": "Your profile → City: tap Change.", "last_from_support": true, "last_at": "\(ago(60 * 24 * 3))", "unread": 0}
        ]}
        """
        return (try? APIClient.decoder.decode(SupportTicketList.self, from: Data(json.utf8))) ?? SupportTicketList(data: [])
    }

    static func supportThread(_ code: String) -> SupportThread? {
        guard let row = supportTickets.data.first(where: { $0.code == code }) else { return nil }
        let now = Date()
        func ago(_ minutes: Int) -> String { now.addingTimeInterval(Double(-minutes * 60)).formatted(.iso8601) }
        let json = """
        {"code": "\(code)", "subject": "\(row.subject)", "open": \(row.open), "closed_by": \(row.closedBy.map { "\"\($0)\"" } ?? "null"),
         "closed_at": \(row.closedAt.map { "\"\($0)\"" } ?? "null"), "created_at": "\(ago(60))", "staff_read_up_to": 1,
         "messages": [
          {"id": 1, "mine": true, "staff": false, "body": "\(row.subject)\\nAfter the update it spins and nothing happens.", "photo_url": null, "file": null, "created_at": "\(ago(60))"},
          {"id": 2, "mine": false, "staff": true, "body": "\(row.lastMessage ?? "")", "photo_url": null, "file": null, "created_at": "\(ago(12))"}
         ]}
        """
        return try? APIClient.decoder.decode(SupportThread.self, from: Data(json.utf8))
    }
}
