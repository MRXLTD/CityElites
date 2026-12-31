import DesignSystem
import Foundation
import Observation
import UIKit

/// `GET /inbox`: one row per booking conversation, newest first.
struct InboxRow: Decodable, Sendable, Identifiable {
    struct Other: Decodable, Sendable {
        let name: String
        let imageUrl: String?
        /// A City Elite creator: the photo wears the crown.
        var elite: Bool? = nil
        let username: String?
    }

    let collaborationId: Int?
    let code: String
    let status: String
    let title: String
    let other: Other
    let lastMessage: String?
    let lastAt: String
    let unread: Int
    /// Where the booking stands: upcoming, requests or past.
    var group: String? = nil
    /// The invitation's photo.
    var imageUrl: String? = nil
    /// They wrote the last message themselves.
    var lastMine: Bool? = nil
    /// What happened last, when that was after the last message (`invited`: the brand asked first).
    var lastEvent: String? = nil
    /// Something was said or done in the last week: what is over stays that long.
    var recent: Bool? = nil

    var id: String { code }
}

struct InboxList: Decodable, Sendable {
    let data: [InboxRow]
}

/// `ThreadMessageResource`
struct ThreadMessage: Decodable, Sendable, Identifiable, Equatable {
    struct File: Decodable, Sendable, Equatable {
        let url: String
        let name: String
        let mime: String
    }

    struct Place: Decodable, Sendable, Equatable {
        let lat: Double
        let lng: Double
    }

    let id: Int
    let mine: Bool
    /// Who of the brand's team wrote it; only the team sees that.
    var author: String? = nil
    let body: String?
    let photoUrl: String?
    let file: File?
    let location: Place?
    let edited: Bool
    let createdAt: String
    /// Still yours to edit or unsend (15 minutes).
    let changeable: Bool

    /// Something for a coloured bubble; a picture is a bubble itself.
    var hasWords: Bool { !(body ?? "").isEmpty || file != nil || location != nil }
}

/// `GET /collaborations/{code}/thread`: the conversation, or what changed since `marker`.
struct ThreadState: Decodable, Sendable {
    struct Event: Decodable, Sendable, Equatable {
        let type: String
        let at: String
        let mine: Bool
        let startsAt: String?
        let anyTime: Bool
    }

    /// What the conversation is about: shown in its first notice.
    struct Invitation: Decodable, Sendable, Equatable {
        let title: String
        let imageUrl: String?
        let startsAt: String?
        let anyTime: Bool
        /// The brand invited; otherwise the creator asked.
        let byBrand: Bool
    }

    let collaborationId: Int
    let code: String
    let status: String
    let title: String
    let other: InboxRow.Other
    let invitation: Invitation?
    let canSend: Bool
    let lockReason: String?
    let messages: [ThreadMessage]
    /// There is more before the first of these messages.
    let hasOlder: Bool?
    let removedIds: [Int]
    let otherReadUpTo: Int
    let marker: String
    /// Goes along with the next question.
    let version: String?
    let events: [Event]
}

/// Nothing new since the last answer, or what there is.
struct ThreadNews: Decodable, Sendable {
    let state: ThreadState?

    private enum Key: String, CodingKey { case unchanged }

    init(from decoder: Decoder) throws {
        let same = try decoder.container(keyedBy: Key.self).decodeIfPresent(Bool.self, forKey: .unchanged)
        state = same == true ? nil : try ThreadState(from: decoder)
    }
}

/// `GET /collaborations/{code}/thread/older`: the messages before one, for scrolling up.
struct OlderMessages: Decodable, Sendable {
    let messages: [ThreadMessage]
    let hasOlder: Bool
}

/// `GET /inbox/summary`: what is new, together and apart: messages in the Inbox,
/// notifications behind the bell on Home, our team's answers under Me.
struct UnreadSummary: Decodable, Sendable {
    let unread: Int
    var messages: Int?
    var updates: Int?
    var support: Int? = nil
    /// The same for their other brands together.
    var elsewhere: Int? = nil
    /// Bookings that wait for this member.
    var bookings: Int? = nil
}

/// The web's words for the inbox (en.ts `inbox.*`).
enum InboxText {
    static func lock(_ reason: String?) -> String {
        switch reason {
        case "not_started": return tr("You can write as soon as the brand begins the conversation or accepts your request.")
        case "not_started_brand": return tr("You can write once you begin the conversation or accept the request.")
        case "closed": return tr("This conversation is closed.")
        default: return tr("You can’t send messages here right now.")
        }
    }

    /// "18:42" today, else "12.12.2026", as on the web.
    static func when(_ iso: String) -> String {
        guard let date = BookingText.parse(iso) else { return "" }
        return Calendar.current.isDateInToday(date) ? time(iso) : BookingText.day(iso)
    }

    static func time(_ iso: String) -> String {
        guard let date = BookingText.parse(iso) else { return "" }
        return date.formatted(Date.FormatStyle().locale(Locale(identifier: "en_GB")).hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
    }
}

/// The red numbers of the tab bar, the bell and Me, checked every 20 seconds (as
/// on the web). A new message plays one chime, anything else
/// that is new another, when the member wants it.
@MainActor
@Observable
final class InboxBadge {
    private(set) var total = 0
    /// The first answer is no news.
    private var knows = false
    private(set) var messages = 0
    /// Behind the bell on Home.
    private(set) var updates = 0
    /// Answers of our team, under Me.
    private(set) var support = 0
    /// Of their other brands: Me says so.
    private(set) var elsewhere = 0
    /// What waits on Bookings: requests, invitations, content (user decision 2026-12-26).
    private(set) var bookings = 0
    /// The one the tab bar shows: an answered booking counts down at once.
    static weak var shown: InboxBadge?

    func watch(_ session: Session) async {
        Self.shown = self
        let login = session.logins
        while !Task.isCancelled, session.logins == login {
            await refresh(session)
            try? await Task.sleep(for: .seconds(20))
        }
    }

    func refresh(_ session: Session) async {
        guard let now = try? await InboxAPI.unread(session: session), !Task.isCancelled else { return }
        let count = now.messages ?? now.unread
        let written = count + (now.support ?? 0)
        if knows, session.me?.notificationSoundEnabled == true {
            if written > messages + support { Chime.conversation.play() } else if (now.updates ?? 0) > updates { Chime.update.play() }
        }
        knows = true
        messages = count
        updates = now.updates ?? 0
        support = now.support ?? 0
        elsewhere = now.elsewhere ?? 0
        bookings = now.bookings ?? 0
        total = now.unread
    }
}

/// Inbox calls. Without a server (a preview build) they use sample data.
@MainActor
enum InboxAPI {
    struct TextBody: Encodable, Sendable { let body: String }
    struct PlaceBody: Encodable, Sendable { let lat: Double; let lng: Double; var body: String? = nil }

    private static var previewOnly: APIError {
        APIError(status: 0, code: "preview", message: tr("This preview build has no server, so nothing can be sent."))
    }

    static func list(session: Session) async throws -> [InboxRow] {
        guard let api = session.api, session.me != nil else { return Sample.inbox }
        let list: InboxList = try await api.get("inbox")
        return list.data
    }

    static func unread(session: Session) async throws -> UnreadSummary {
        guard let api = session.api, session.me != nil else {
            let messages = Sample.inbox.reduce(0) { $0 + $1.unread }
            let support = Sample.supportTickets.data.reduce(0) { $0 + $1.unread }
            return UnreadSummary(unread: messages + Sample.activity.unread + support, messages: messages, updates: Sample.activity.unread, support: support, bookings: 2)
        }
        return try await api.get("inbox/summary")
    }

    /// The first call (after 0) gives the latest 50; later ones only what is
    /// new since `version`, or nil.
    static func thread(_ code: String, after: Int, since: String?, version: String?, session: Session) async throws -> ThreadState? {
        guard let api = session.api, session.me != nil else {
            guard let thread = Sample.thread(code) else {
                throw APIError(status: 404, code: "not_found", message: tr("Could not load this conversation."))
            }
            return thread
        }
        var path = "collaborations/\(code)/thread?after=\(after)&version=\(version ?? "")"
        if let since, let encoded = since.addingPercentEncoding(withAllowedCharacters: .alphanumerics) {
            path += "&since=\(encoded)"
        }
        let news: ThreadNews = try await api.get(path)
        return news.state
    }

    static func older(_ code: String, before id: Int, session: Session) async throws -> OlderMessages {
        guard let api = session.api, session.me != nil else { return OlderMessages(messages: [], hasOlder: false) }
        return try await api.get("collaborations/\(code)/thread/older?before=\(id)")
    }

    static func send(text: String, to code: String, session: Session) async throws -> ThreadMessage {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.post("collaborations/\(code)/messages", TextBody(body: text))
    }

    static func send(place: PlaceBody, to code: String, session: Session) async throws -> ThreadMessage {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.post("collaborations/\(code)/messages", place)
    }

    static func send(file: APIClient.FilePart, text: String, to code: String, session: Session) async throws -> ThreadMessage {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.upload("collaborations/\(code)/messages", fields: text.isEmpty ? [:] : ["body": text], file: file)
    }

    static func edit(_ id: Int, text: String, session: Session) async throws -> ThreadMessage {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.patch("messages/\(id)", TextBody(body: text))
    }

    static func unsend(_ id: Int, session: Session) async throws {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        let _: Empty = try await api.delete("messages/\(id)")
    }

    /// A private attachment's bytes (photos and files need the token).
    static func attachment(_ sitePath: String, session: Session) async throws -> Data {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        if let cached = AttachmentCache.shared.data[sitePath] { return cached }
        let data = try await api.data(sitePath: sitePath)
        AttachmentCache.shared.data[sitePath] = data
        return data
    }
}

/// Downloaded attachments for this run of the app (photos are re-shown as the thread scrolls).
@MainActor
final class AttachmentCache {
    static let shared = AttachmentCache()
    var data: [String: Data] = [:]
}
