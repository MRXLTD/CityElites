import DesignSystem
import SwiftUI

/// `GET /notifications`: the 30 most recent, newest first, and the unread count.
struct ActivityList: Decodable, Sendable {
    struct Item: Decodable, Sendable, Identifiable {
        struct Subject: Decodable, Sendable { let name: String; let username: String }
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

    static func unread(_ session: Session) async -> Int {
        guard let api = session.api, session.me != nil else { return 2 }
        return (try? await api.get("notifications", as: ActivityList.self).unread) ?? 0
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
        case ("inbox", 2): return .thread(parts[1])
        case ("me", 3) where parts[1] == "support": return .supportTicket(parts[2])
        case ("discover", 2), ("explore", 2): return .invitation(parts[1])
        case (nil, _): return nil
        // A section of the app (older notifications link to a list, such as
        // /inbox), never a member called "inbox".
        case (let first?, 1) where sections.contains(first): return nil
        case (let first?, 1): return .profile(first)
        default: return nil
        }
    }
}

/// Activity: requests, bookings and messages, the newest first. Opening the
/// screen marks everything read (as the web does).
struct ActivityScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var list: ActivityList?
    @State private var failure: String?

    var body: some View {
        Group {
            if let list, list.data.isEmpty {
                ContentUnavailableView {
                    Label("No notifications yet", systemImage: "bell")
                } description: {
                    Text("New messages, requests and booking updates show up here.")
                }
            } else if let list {
                List(list.data) { item in
                    if let route = ActivityAPI.route(item.url) {
                        NavigationLink(value: route) { ActivityRow(item: item) }
                            .listRowBackground(theme.bg)
                            .listRowSeparator(item.id == list.data.first?.id ? .hidden : .automatic, edges: .top)
                    } else {
                        ActivityRow(item: item).listRowBackground(theme.bg)
                            .listRowSeparator(item.id == list.data.first?.id ? .hidden : .automatic, edges: .top)
                    }
                }
                .listStyle(.plain)
                .refreshable { await load() }
            } else if let failure {
                PageScrollView { FormMessage(failure).padding(20) }
            } else {
                ProgressView().frame(maxWidth: .infinity, maxHeight: .infinity)
            }
        }
        .scrollContentBackground(.hidden)
        .background(theme.bg)
        // No visible title (user decision 2026-12-19); the bar keeps the name
        // for Back menus and VoiceOver.
        .navigationTitle("Recent Activity")
        .navigationBarTitleDisplayMode(.inline)
        .toolbar { ToolbarItem(placement: .principal) { Color.clear.frame(width: 1, height: 1) } }
        .task {
            await load()
            if (list?.unread ?? 0) > 0 { await ActivityAPI.markAllRead(session) }
        }
    }

    private func load() async {
        do {
            list = try await ActivityAPI.list(session)
            failure = nil
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

struct ActivityRow: View {
    @Environment(\.theme) private var theme
    let item: ActivityList.Item

    /// Laid out like an Inbox row (user decision 2026-12-18): photo, the
    /// title in bold with the time on the right, then the line below it.
    var body: some View {
        HStack(spacing: 14) {
            if let subject = item.subject {
                Avatar(name: subject.name, imageURL: item.imageUrl.flatMap(URL.init(string:)), size: 56)
            } else {
                Image(systemName: icon)
                    .font(.title3)
                    .foregroundStyle(theme.accent)
                    .frame(width: 56, height: 56)
                    .background(theme.surface, in: Circle())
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
