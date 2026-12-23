import DesignSystem
import SwiftUI

/// The Inbox (the web's /inbox), in two tabs (user decision 2026-12-23):
/// Messages, one conversation per booking with unread counts, and Updates,
/// what happened to requests and bookings. Opening Updates marks them read.
/// The tab bar's badge counts both.
struct InboxScreen: View {
    enum Tab: Hashable { case messages, updates }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    let badge: InboxBadge

    @State private var tab: Tab = LaunchOptions.showsUpdates ? .updates : .messages
    @State private var rows: [InboxRow]?
    @State private var updates: ActivityList?
    @State private var failure: String?
    @State private var path: [AppRoute] = LaunchOptions.openThread.map { [.thread($0)] } ?? []

    var body: some View {
        NavigationStack(path: $path) {
            List {
                TabSlider("Inbox", selection: $tab, options: [
                    (value: .messages, label: badge.messages > 0 ? "Messages \(badge.messages)" : "Messages"),
                    (value: .updates, label: badge.updates > 0 ? "Updates \(badge.updates)" : "Updates"),
                ])
                .listRowInsets(EdgeInsets(top: 0, leading: 20, bottom: 14, trailing: 20))
                .listRowBackground(theme.bg)
                .listRowSeparator(.hidden)
                if let failure {
                    FormMessage(failure).listRowBackground(theme.bg).listRowSeparator(.hidden)
                }
                switch tab {
                case .messages: messages
                case .updates: news
                }
            }
            .listStyle(.plain)
            // The same top margin as Me (user decision 2026-12-19).
            .contentMargins(.top, 26, for: .scrollContent)
            .scrollContentBackground(.hidden)
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard)
            .refreshable { await load() }
            .onAppear { Task { await load() } }
            .onChange(of: tab) {
                failure = nil
                Task { await load() }
            }
        }
    }

    @ViewBuilder
    private var messages: some View {
        if let rows {
            if rows.isEmpty {
                EmptyList(systemImage: "bubble.left.and.bubble.right", title: "No conversations yet",
                          message: "A conversation opens as soon as you send or receive a request.")
                    .listRowBackground(theme.bg)
                    .listRowSeparator(.hidden)
            }
            ForEach(rows) { row in
                NavigationLink(value: AppRoute.thread(row.code)) {
                    InboxRowView(row: row)
                }
                .listRowBackground(theme.bg)
                .listRowSeparatorTint(theme.border)
                // No line above the first row (user decision 2026-12-19).
                .listRowSeparator(row.id == rows.first?.id ? .hidden : .automatic, edges: .top)
            }
        } else if failure == nil {
            waiting
        }
    }

    @ViewBuilder
    private var news: some View {
        if let updates {
            if updates.data.isEmpty {
                EmptyList(systemImage: "bell", title: "No updates yet", message: "Requests, bookings and reminders show up here.")
                    .listRowBackground(theme.bg)
                    .listRowSeparator(.hidden)
            }
            ForEach(updates.data) { item in
                Group {
                    if let route = ActivityAPI.route(item.url) {
                        NavigationLink(value: route) { ActivityRow(item: item) }
                    } else {
                        ActivityRow(item: item)
                    }
                }
                .listRowBackground(theme.bg)
                .listRowSeparatorTint(theme.border)
                .listRowSeparator(item.id == updates.data.first?.id ? .hidden : .automatic, edges: .top)
            }
        } else if failure == nil {
            waiting
        }
    }

    private var waiting: some View {
        ProgressView().frame(maxWidth: .infinity).listRowBackground(theme.bg).listRowSeparator(.hidden)
    }

    private func load() async {
        do {
            switch tab {
            case .messages:
                rows = try await InboxAPI.list(session: session)
            case .updates:
                let list = try await ActivityAPI.list(session)
                updates = list
                // Seen: the dots stay for this look, the badge goes.
                if list.unread > 0 { await ActivityAPI.markAllRead(session) }
            }
            failure = nil
            await badge.refresh(session)
        } catch is CancellationError {
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

struct InboxRowView: View {
    @Environment(\.theme) private var theme
    let row: InboxRow

    var body: some View {
        HStack(spacing: 14) {
            Avatar(name: row.other.name, imageURL: row.other.imageUrl.flatMap(URL.init(string:)), size: 56)
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline) {
                    Text(row.other.name)
                        .font(.headline)
                        .foregroundStyle(theme.fg)
                        .lineLimit(1)
                    Spacer(minLength: 8)
                    Text(InboxText.when(row.lastAt))
                        .font(.footnote)
                        .foregroundStyle(row.unread > 0 ? theme.accent : theme.fgSubtle)
                }
                Text(row.title)
                    .font(.subheadline)
                    .foregroundStyle(theme.fg)
                    .lineLimit(1)
                HStack(alignment: .top) {
                    Text(row.lastMessage ?? "No messages yet")
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                        .lineLimit(2)
                    Spacer(minLength: 8)
                    if row.unread > 0 {
                        Text("\(row.unread)")
                            .font(.caption.weight(.semibold))
                            .foregroundStyle(theme.actionFg)
                            .frame(minWidth: 22, minHeight: 22)
                            .background(theme.action, in: Capsule())
                            .accessibilityLabel("\(row.unread) unread")
                    }
                }
            }
        }
        .padding(.vertical, 6)
    }
}
