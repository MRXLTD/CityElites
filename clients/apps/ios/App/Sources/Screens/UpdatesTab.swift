import DesignSystem
import SwiftUI

/// `GET /notifications`: the 30 most recent, newest first, and the unread count.
struct ActivityList: Decodable, Sendable {
    struct Item: Decodable, Sendable, Identifiable {
        struct Subject: Decodable, Sendable { let name: String; let username: String; var elite: Bool? = nil }
        let id: Int
        let type: String
        let category: String
        let title: String
        /// Line one (the member) and two (what happened); older servers send neither.
        let headline: String?
        let action: String?
        let body: String?
        let url: String?
        let imageUrl: String?
        let subject: Subject?
        let read: Bool
        let createdAt: String
    }

    let data: [Item]
    let unread: Int
}

@MainActor
enum ActivityAPI {
    static func list(_ session: Session) async throws -> ActivityList {
        guard let api = session.api, session.me != nil else { return Sample.activity }
        return try await api.get("notifications")
    }

    static func markAllRead(_ session: Session) async {
        guard let api = session.api, session.me != nil else { return }
        _ = try? await api.post("notifications/read", Empty(), as: Empty.self)
    }

    /// Where a notification's link goes in the app: bookings and requests,
    /// conversations, invitations and profiles. Anything else stays put.
    private static let sections: Set<String> = [
        "activity", "settings", "me", "inbox", "bookings", "requests", "discover", "explore",
        "card", "scan", "house", "club", "invitations", "login", "join", "activate",
        "how-it-works", "about", "contact", "gallery", "admin", "password", "welcome",
    ]

    static func route(_ url: String?) -> AppRoute? {
        guard let url, let path = URLComponents(string: url)?.path else { return nil }
        let parts = path.split(separator: "/").map(String.init)
        switch (parts.first, parts.count) {
        case ("bookings", 2), ("requests", 2), ("bookings", 3): return .booking(parts[1])
        // Our team's conversations begin with a T.
        case ("inbox", 2): return parts[1].hasPrefix("T") ? .supportTicket(parts[1]) : .thread(parts[1])
        case ("me", 3) where parts[1] == "support": return .supportTicket(parts[2])
        case ("discover", 2), ("explore", 2): return .invitation(parts[1])
        // A brand's own pages.
        case ("invitations", 2): return .houseInvitation(parts[1])
        case ("house", 2) where parts[1] == "locations": return .locations
        case (nil, _): return nil
        // A section of the app (older notifications link to a list, such as
        // /inbox), never a member called "inbox".
        case (let first?, 1) where sections.contains(first): return nil
        case (let first?, 1): return .profile(first)
        default: return nil
        }
    }
}

/// One update in the Inbox.
struct ActivityRow: View {
    @Environment(\.theme) private var theme
    let item: ActivityList.Item

    /// Laid out like an Inbox row (user decision 2026-12-18): photo, the
    /// title in bold with the time on the right, then the line below it.
    var body: some View {
        HStack(spacing: 14) {
            if let subject = item.subject {
                Avatar(name: subject.name, imageURL: item.imageUrl.url, size: 56, elite: subject.elite == true)
            } else {
                Image(systemName: icon)
                    .font(.title3)
                    .foregroundStyle(theme.accent)
                    .frame(width: 56, height: 56)
                    .background(theme.surfaceRaised, in: Circle())
            }
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline) {
                    Text(item.headline ?? item.title)
                        .font(.headline)
                        .foregroundStyle(theme.fg)
                        .lineLimit(2)
                    Spacer(minLength: 8)
                    Text(InboxText.when(item.createdAt))
                        .font(.footnote)
                        .foregroundStyle(item.read ? theme.fgSubtle : theme.accent)
                }
                HStack(alignment: .top) {
                    VStack(alignment: .leading, spacing: 2) {
                        // The name first, then what happened (user decision 2026-12-19).
                        if let action = item.action, !action.isEmpty {
                            Text(action).font(.subheadline).foregroundStyle(theme.fg).lineLimit(2)
                        }
                        if let body = item.body, !body.isEmpty {
                            Text(body).font(.subheadline).foregroundStyle(theme.fgMuted).lineLimit(2)
                        }
                    }
                    Spacer(minLength: 8)
                    if !item.read {
                        Circle().fill(theme.action).frame(width: 10, height: 10).padding(.top, 5)
                            .accessibilityLabel("Unread")
                    }
                }
            }
        }
        .padding(.vertical, 6)
        .accessibilityElement(children: .combine)
    }

    private var icon: String {
        let type = item.type
        if type.contains("message") || type.contains("chat") { return "bubble.left.and.bubble.right" }
        if type.contains("reminder") { return "clock" }
        if type.contains("rating") { return "star" }
        if type.contains("reschedule") || type.contains("visit") { return "calendar" }
        return "bell"
    }
}
