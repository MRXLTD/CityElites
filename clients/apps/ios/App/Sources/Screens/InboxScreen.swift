import DesignSystem
import SwiftUI

/// The Inbox (the web's /inbox): whatever somebody has written, only people (user
/// decision 2026-12-30). What happened is behind the bell on Home, our own team
/// under Me → Member support. Tabs choose which conversations it shows; what is over
/// is opened from its booking and stands here only while something in it is unread.
struct InboxScreen: View {
    enum Filter: String, CaseIterable {
        case all, unread, upcoming, requests
        var label: String {
            switch self {
            case .all: return tr("All")
            case .unread: return tr("Unread")
            case .upcoming: return tr("Upcoming")
            case .requests: return tr("Requests")
            }
        }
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
            TabPages(tr("Which conversations"), title: tr("Inbox"), selection: $filter, options: Filter.allCases.map { (value: $0, label: $0.label) }) {
                EmptyView()
            } page: { open in
                page(open)
            }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard, path: $path)
            .onAppear { Task { await load() } }
        }
    }

    private func page(_ filter: Filter) -> some View {
        PageScrollView {
            VStack(spacing: 12) {
                if let failure { FormMessage(failure) }
                if rows != nil {
                    let shown = shown(filter)
                    if shown.isEmpty { nothing } else { list(shown) }
                } else if failure == nil {
                    LoadingRows(6, lead: .photo)
                }
            }
            .padding(.horizontal, 20)
            .padding(.top, 12)
            .padding(.bottom, 32)
        }
        .refreshable { await load() }
    }

    /// One list on one surface (user decision 2026-12-30).
    private func list(_ shown: [InboxRow]) -> some View {
        LazyVStack(spacing: 0) {
            ForEach(shown) { row in
                if row.id != shown.first?.id { Divider().overlay(theme.border).padding(.leading, 112) }
                NavigationLink(value: AppRoute.thread(row.code)) { ConversationCard(row: row, forBrand: session.shown?.isBrand == true) }.buttonStyle(.plain)
            }
        }
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1).allowsHitTesting(false) }
    }

    /// What is over leaves a week after the last thing in it; its booking still opens it.
    private var open: [InboxRow] { (rows ?? []).filter { $0.group != "past" || $0.unread > 0 || $0.recent == true } }

    private func shown(_ filter: Filter) -> [InboxRow] {
        open.filter { row in
            switch filter {
            case .all: return true
            case .unread: return row.unread > 0
            default: return row.group == filter.rawValue
            }
        }
    }

    @ViewBuilder
    private var nothing: some View {
        if open.isEmpty {
            EmptyList(systemImage: "bubble.left.and.bubble.right", title: tr("No conversations yet"),
                      message: tr("Every request and booking has its conversation here."))
        } else {
            EmptyList(systemImage: "bubble.left.and.bubble.right", title: tr("No conversations here"), message: tr("Choose All to see every conversation."))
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

/// Two photos, the large one of what matters more: a brand sees the creator with the
/// invitation at the corner, a creator the invitation with the brand's (user decision
/// 2026-12-30); then who, what it is about and what was written last.
struct ConversationCard: View {
    @Environment(\.theme) private var theme
    let row: InboxRow
    let forBrand: Bool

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
                    RedCount(row.unread, label: tr("\(row.unread) unread"))
                }
                .frame(minHeight: 20)
            }
        }
        .padding(12)
        .padding(.trailing, 4)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }

    private var last: String {
        guard let message = row.lastMessage else {
            guard let event = row.lastEvent else { return tr("No messages yet") }
            return event == "invited" ? tr("Invitation sent") : BookingText.event(event)
        }
        return row.lastMine == true ? tr("You: \(message)") : message
    }

    private var photo: some View {
        large
            .frame(width: 80, height: 80)
            .clipShape(TokenShape(theme.radius.md))
            .overlay(alignment: .topTrailing) {
                if forBrand, row.other.elite == true { EliteBubble(width: 22).offset(x: 6, y: -6) }
            }
            .overlay(alignment: .bottomTrailing) {
                small
                    .padding(2)
                    .background(theme.surface, in: Circle())
                    .offset(x: 10, y: 6)
            }
            .accessibilityHidden(true)
    }

    @ViewBuilder
    private var large: some View {
        if let url = (forBrand ? row.other.imageUrl : row.imageUrl).url {
            RemotePhoto(url: url, seed: row.id.count)
        } else if forBrand {
            Text(initials).font(.title3.weight(.medium)).foregroundStyle(theme.fg)
                .frame(maxWidth: .infinity, maxHeight: .infinity).background(theme.surfaceRaised)
        } else {
            PhotoPlaceholder(seed: row.title.count)
        }
    }

    @ViewBuilder
    private var small: some View {
        if forBrand { Avatar(name: row.title, imageURL: row.imageUrl.url, size: 36) } else { Avatar(name: row.other.name, imageURL: row.other.imageUrl.url, size: 36) }
    }

    private var initials: String { row.other.name.split(separator: " ").prefix(2).compactMap { $0.first.map(String.init) }.joined().uppercased() }
}
