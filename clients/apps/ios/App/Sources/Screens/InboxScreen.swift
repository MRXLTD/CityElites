import DesignSystem
import SwiftUI

/// The Inbox (the web's /inbox): whatever somebody has written, only people (user
/// decision 2026-12-30). What happened is behind the bell on Home, our own team
/// under Me → Member support. Pills choose which conversations it shows.
struct InboxScreen: View {
    enum Filter: String, CaseIterable {
        case all, unread, upcoming, requests, past
        var label: String { rawValue.capitalized }
    }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    let badge: InboxBadge

    @State private var filter: Filter = .all
    @State private var rows: [InboxRow]?
    @State private var failure: String?
    @State private var path: [AppRoute] = LaunchOptions.openThread.map { [.thread($0)] } ?? []

    var body: some View {
        NavigationStack(path: $path) {
            ChipsPage("Inbox") {
                if rows?.isEmpty == false {
                    FilterChips("Which conversations", selection: $filter, options: Filter.allCases.map { (value: $0, label: $0.label) })
                }
            } content: {
                PageScrollView {
                    LazyVStack(spacing: 12) {
                        if let failure { FormMessage(failure) }
                        if rows != nil {
                            if shown.isEmpty { nothing }
                            ForEach(shown) { row in
                                NavigationLink(value: AppRoute.thread(row.code)) { ConversationCard(row: row) }.buttonStyle(.plain)
                            }
                        } else if failure == nil {
                            ProgressView().padding(.top, 40)
                        }
                    }
                    .padding(.horizontal, 20)
                    .padding(.top, 12)
                    .padding(.bottom, 32)
                }
                .refreshable { await load() }
            }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard, path: $path)
            .onAppear { Task { await load() } }
        }
    }

    private var shown: [InboxRow] {
        (rows ?? []).filter { row in
            switch filter {
            case .all: return true
            case .unread: return row.unread > 0
            default: return row.group == filter.rawValue
            }
        }
    }

    @ViewBuilder
    private var nothing: some View {
        if rows?.isEmpty == true {
            EmptyList(systemImage: "bubble.left.and.bubble.right", title: "No conversations yet",
                      message: "Once a booking is confirmed, you can start a conversation from its page.")
        } else {
            EmptyList(systemImage: "bubble.left.and.bubble.right", title: "No conversations here", message: "Choose All to see every conversation.")
        }
    }

    private func load() async {
        do {
            rows = try await InboxAPI.list(session: session)
            failure = nil
            await badge.refresh(session)
        } catch is CancellationError {
        } catch {
            session.handle(error)
            if rows == nil { failure = error.localizedDescription }
        }
    }
}

/// The invitation's photo with the other side on it, then who, what it is about and
/// what was written last (user decision 2026-12-30).
struct ConversationCard: View {
    @Environment(\.theme) private var theme
    let row: InboxRow

    var body: some View {
        HStack(spacing: 20) {
            photo
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline, spacing: 10) {
                    Text(row.other.name).font(.headline).foregroundStyle(theme.fg).lineLimit(1)
                    Spacer(minLength: 0)
                    Text(InboxText.when(row.lastAt)).font(.footnote).foregroundStyle(theme.fgMuted).layoutPriority(1)
                }
                Text(row.title).font(.subheadline).foregroundStyle(theme.fgMuted).lineLimit(1)
                HStack(spacing: 10) {
                    Text(last)
                        .font(.subheadline.weight(row.unread > 0 ? .medium : .regular))
                        .foregroundStyle(row.unread > 0 ? theme.fg : theme.fgMuted)
                        .lineLimit(1)
                    Spacer(minLength: 0)
                    RedCount(row.unread, label: "\(row.unread) unread")
                }
                .frame(minHeight: 20)
            }
        }
        .padding(12)
        .padding(.trailing, 4)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        .contentShape(TokenShape(theme.radius.lg))
        .accessibilityElement(children: .combine)
    }

    private var last: String {
        guard let message = row.lastMessage else { return "No messages yet" }
        return row.lastMine == true ? "You: \(message)" : message
    }

    private var photo: some View {
        Group {
            if let url = row.imageUrl.url { RemotePhoto(url: url, seed: row.id.count) } else { PhotoPlaceholder(seed: row.title.count) }
        }
        .frame(width: 80, height: 80)
        .clipShape(TokenShape(theme.radius.md))
        .overlay(alignment: .bottomTrailing) {
            Avatar(name: row.other.name, imageURL: row.other.imageUrl.url, size: 36, elite: row.other.elite == true)
                .padding(2)
                .background(theme.surface, in: Circle())
                .offset(x: 10, y: 6)
        }
        .accessibilityHidden(true)
    }
}
