import DesignSystem
import SwiftUI

/// The Inbox (the web's /inbox), in two tabs (user decision 2026-12-23):
/// Messages, one conversation per booking with unread counts, and Updates,
/// what happened to requests and bookings. Opening Updates marks them read.
/// Both lists stand on a rounded surface, as on the web (user decision 2026-12-26).
/// The tab bar's badge counts both.
struct InboxScreen: View {
    enum Tab: Hashable { case messages, updates }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Environment(\.tabStart) private var start
    @Binding var showsCard: Bool
    let badge: InboxBadge

    @State private var tab: Tab = LaunchOptions.showsUpdates ? .updates : .messages
    @State private var rows: [InboxRow]?
    @State private var updates: ActivityList?
    @State private var failure: String?
    @State private var path: [AppRoute] = LaunchOptions.openThread.map { [.thread($0)] } ?? []
    @State private var hasStarted = false

    var body: some View {
        NavigationStack(path: $path) {
            TabPages("Inbox", title: tab == .messages ? "Messages" : "Updates", selection: $tab, options: [
                (value: Tab.messages, label: badge.messages > 0 ? "Messages \(badge.messages)" : "Messages"),
                (value: Tab.updates, label: badge.updates > 0 ? "Updates \(badge.updates)" : "Updates"),
            ]) { page in
                list(page)
            }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard, path: $path)
            .onAppear {
                if !hasStarted, start.showsUpdates { tab = .updates }
                hasStarted = true
                Task { await load() }
            }
            .onChange(of: tab) {
                failure = nil
                Task { await load() }
            }
        }
    }

    private func list(_ page: Tab) -> some View {
        List {
            if page == tab, let failure {
                FormMessage(failure).listRowBackground(Color.clear).listRowSeparator(.hidden)
            }
            Section {
                switch page {
                case .messages: messages
                case .updates: news
                }
            }
        }
        .listStyle(.insetGrouped)
        // As wide as the title and the slider above it.
        .contentMargins(.horizontal, 20, for: .scrollContent)
        .contentMargins(.top, 12, for: .scrollContent)
        .contentMargins(.bottom, 16, for: .scrollContent)
        .scrollContentBackground(.hidden)
        .background(theme.bg)
        .refreshable { await load() }
    }

    @ViewBuilder
    private var messages: some View {
        if let rows {
            if rows.isEmpty {
                EmptyList(systemImage: "bubble.left.and.bubble.right", title: "No conversations yet",
                          message: "Once a booking is confirmed, you can start a conversation from its page.")
                    .listRowBackground(Color.clear)
                    .listRowSeparator(.hidden)
            }
            ForEach(rows) { row in
                NavigationLink(value: row.isSupport ? AppRoute.supportTicket(row.code) : AppRoute.thread(row.code)) {
                    InboxRowView(row: row)
                }
                .modifier(InboxLine())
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
                    .listRowBackground(Color.clear)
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
                .modifier(InboxLine())
            }
        } else if failure == nil {
            waiting
        }
    }

    private var waiting: some View {
        ProgressView().frame(maxWidth: .infinity).listRowBackground(Color.clear).listRowSeparator(.hidden)
    }

    private func load() async {
        let wanted = tab
        do {
            switch wanted {
            case .messages:
                rows = try await InboxAPI.list(session: session)
            case .updates:
                let list = try await ActivityAPI.list(session)
                updates = list
                // Seen: the dots stay for this look, the badge goes.
                if list.unread > 0 { await ActivityAPI.markAllRead(session) }
            }
            if wanted == tab { failure = nil }
            await badge.refresh(session)
        } catch is CancellationError {
            return
        } catch {
            session.handle(error)
            if wanted == tab { failure = error.localizedDescription }
            return
        }
        // The other tab quietly, once, so it is there when swiped to. Updates
        // are only marked read when their tab is open.
        if wanted == .messages, updates == nil {
            let list = try? await ActivityAPI.list(session)
            if updates == nil { updates = list }
        } else if wanted == .updates, rows == nil {
            let list = try? await InboxAPI.list(session: session)
            if rows == nil { rows = list }
        }
    }
}

/// A row of either list: on the surface, its line beginning where the words do. Left
/// alone, a line begins at a row's first text, which can be the initials in a photo's place.
private struct InboxLine: ViewModifier {
    @Environment(\.theme) private var theme

    func body(content: Content) -> some View {
        content
            .alignmentGuide(.listRowSeparatorLeading) { _ in 70 }
            .listRowBackground(theme.surface)
            .listRowSeparatorTint(theme.border)
    }
}

struct InboxRowView: View {
    @Environment(\.theme) private var theme
    let row: InboxRow

    var body: some View {
        HStack(spacing: 14) {
            if row.isSupport {
                SupportAvatar(size: 56)
            } else {
                Avatar(name: row.other.name, imageURL: row.other.imageUrl.url, size: 56, elite: row.other.elite == true)
            }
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
                    } else if row.isSupport, row.status == "closed" {
                        StatusPill("Closed", tone: .neutral)
                    }
                }
            }
        }
        .padding(.vertical, 6)
    }
}
