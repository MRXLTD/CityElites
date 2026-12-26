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

    /// `booking` or `support` (our team, user decision 2026-12-26).
    var kind: String? = nil
    let collaborationId: Int?
    let code: String
    let status: String
    let title: String
    let other: Other
    let lastMessage: String?
    let lastAt: String
    let unread: Int

    var id: String { code }
    var isSupport: Bool { kind == "support" }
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

/// `GET /inbox/summary`: the Inbox badge (both tabs), and each tab's share.
struct UnreadSummary: Decodable, Sendable {
    let unread: Int
    var messages: Int?
    var updates: Int?
    /// The same for their other brands together.
    var elsewhere: Int? = nil
    /// Bookings that wait for this member.
    var bookings: Int? = nil
}

/// The web's words for the inbox (en.ts `inbox.*`).
enum InboxText {
    static func lock(_ reason: String?) -> String {
        switch reason {
        case "not_started": return "The conversation opens when the brand starts it or accepts your request."
        case "not_started_brand": return "The conversation opens once you start it or accept the request."
        case "closed": return "This conversation is closed."
        default: return "You can’t send messages here right now."
        }
    }

    /// "18:42" today, "Yesterday", "Mon" this week, else "12 Dec".
    static func when(_ iso: String) -> String {
        guard let date = BookingText.parse(iso) else { return "" }
        let calendar = Calendar.current
        let gb = Locale(identifier: "en_GB")
        if calendar.isDateInToday(date) {
            return date.formatted(Date.FormatStyle().locale(gb).hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
        }
        if calendar.isDateInYesterday(date) { return "Yesterday" }
        if let days = calendar.dateComponents([.day], from: date, to: .now).day, days < 7 {
            return date.formatted(Date.FormatStyle().locale(gb).weekday(.abbreviated))
        }
        return date.formatted(Date.FormatStyle().locale(gb).day().month(.abbreviated))
    }

    static func time(_ iso: String) -> String {
        guard let date = BookingText.parse(iso) else { return "" }
        return date.formatted(Date.FormatStyle().locale(Locale(identifier: "en_GB")).hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
    }
}

/// Inbox calls. Without a server (a preview build) they use sample data.
/// The Inbox tab's badge: unread messages and updates together, checked every
/// 20 seconds (as on the web). A new message plays the chime when the member
/// wants it; an update never does.
@MainActor
@Observable
final class InboxBadge {
    private(set) var total = 0
    private(set) var messages = 0
    private(set) var updates = 0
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
        if count > messages, session.me?.notificationSoundEnabled == true { Chime.play() }
        messages = count
        updates = now.updates ?? 0
        elsewhere = now.elsewhere ?? 0
        bookings = now.bookings ?? 0
        total = now.unread
    }
}

@MainActor
enum InboxAPI {
    struct TextBody: Encodable, Sendable { let body: String }
    struct PlaceBody: Encodable, Sendable { let lat: Double; let lng: Double }

    private static var previewOnly: APIError {
        APIError(status: 0, code: "preview", message: "This preview build has no server, so nothing can be sent.")
    }

    static func list(session: Session) async throws -> [InboxRow] {
        guard let api = session.api, session.me != nil else { return Sample.inbox }
        let list: InboxList = try await api.get("inbox")
        return list.data
    }

    static func unread(session: Session) async throws -> UnreadSummary {
        guard let api = session.api, session.me != nil else {
            let messages = Sample.inbox.reduce(0) { $0 + $1.unread }
            return UnreadSummary(unread: messages + Sample.activity.unread, messages: messages, updates: Sample.activity.unread, bookings: 2)
        }
        return try await api.get("inbox/summary")
    }

    /// The first call (after 0) gives the latest 50; later ones only what is
    /// new since `version`, or nil.
    static func thread(_ code: String, after: Int, since: String?, version: String?, session: Session) async throws -> ThreadState? {
        guard let api = session.api, session.me != nil else {
            guard let thread = Sample.thread(code) else {
                throw APIError(status: 404, code: "not_found", message: "Could not load this conversation.")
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

    static func send(file: APIClient.FilePart, to code: String, session: Session) async throws -> ThreadMessage {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.upload("collaborations/\(code)/messages", fields: [:], file: file)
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
