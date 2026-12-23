import DesignSystem
import SwiftUI

/// The Inbox (the web's /inbox): one conversation per booking, newest first,
/// with unread counts. A conversation opens its thread.
struct InboxScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool

    @State private var rows: [InboxRow]?
    @State private var failure: String?
    @State private var path: [AppRoute] = LaunchOptions.openThread.map { [.thread($0)] } ?? []

    var body: some View {
        NavigationStack(path: $path) {
            List {
                if let failure {
                    FormMessage(failure).listRowBackground(theme.bg)
                }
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
                    ProgressView().frame(maxWidth: .infinity).listRowBackground(theme.bg).listRowSeparator(.hidden)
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
        }
    }

    private func load() async {
        do {
            rows = try await InboxAPI.list(session: session)
            failure = nil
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
