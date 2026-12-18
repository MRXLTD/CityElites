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
    static func route(_ url: String?) -> AppRoute? {
        guard let url, let path = URLComponents(string: url)?.path else { return nil }
        let parts = path.split(separator: "/").map(String.init)
        switch (parts.first, parts.count) {
        case ("bookings", 2), ("requests", 2), ("bookings", 3): return .booking(parts[1])
        case ("inbox", 2): return .thread(parts[1])
        case ("discover", 2), ("explore", 2): return .invitation(parts[1])
        case ("activity", _), ("settings", _), ("me", _), (nil, _): return nil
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
                    } else {
                        ActivityRow(item: item).listRowBackground(theme.bg)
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
        .navigationTitle("Activity")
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

    var body: some View {
        HStack(alignment: .top, spacing: 14) {
            if let subject = item.subject {
                Avatar(name: subject.name, imageURL: item.imageUrl.flatMap(URL.init(string:)), size: 48)
            } else {
                Image(systemName: icon)
                    .font(.title3)
                    .foregroundStyle(theme.accent)
                    .frame(width: 48, height: 48)
                    .background(theme.surface, in: TokenShape(theme.radius.md))
            }
            VStack(alignment: .leading, spacing: 4) {
                Text(item.title)
                    .font(.subheadline.weight(item.read ? .regular : .semibold))
                    .foregroundStyle(theme.fg)
                if let body = item.body, !body.isEmpty {
                    Text(body).font(.subheadline).foregroundStyle(theme.fgMuted).lineLimit(2)
                }
                Text(InboxText.when(item.createdAt)).font(.caption).foregroundStyle(theme.fgSubtle)
            }
            Spacer(minLength: 0)
            if !item.read {
                Circle().fill(theme.accent).frame(width: 8, height: 8).padding(.top, 6)
                    .accessibilityLabel("Unread")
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
