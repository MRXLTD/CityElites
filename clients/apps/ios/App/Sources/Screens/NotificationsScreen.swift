import DesignSystem
import SwiftUI

/// `GET /notifications`: what waits for an answer, the 30 most recent of what
/// happened, newest first, and how many are new.
struct ActivityList: Decodable, Sendable {
    /// A booking that waits for this member, until it is done.
    struct Waiting: Decodable, Sendable, Identifiable {
        let code: String
        let title: String
        let invitation: String?
        let startsAt: String?
        var anyTime: Bool? = nil
        /// What its button says, and where it leads.
        let button: String
        let url: String
        let name: String
        let imageUrl: String?
        var elite: Bool? = nil
        let new: Bool
        var id: String { code }

        var detail: String {
            [invitation, startsAt.map { BookingText.slot($0, anyTime: anyTime == true) }].compactMap { $0 }.joined(separator: " · ")
        }
    }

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

    var waiting: [Waiting]? = nil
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
        "activity", "notifications", "settings", "me", "inbox", "bookings", "requests", "discover", "explore",
        "card", "scan", "house", "club", "invitations", "login", "join", "activate",
        "how-it-works", "about", "contact", "gallery", "admin", "password", "welcome",
    ]

    /// The first part of a link's path: which list it is about, when it names no page.
    static func section(_ url: String?) -> String {
        guard let url, let path = URLComponents(string: url)?.path else { return "" }
        return path.split(separator: "/").first.map(String.init) ?? ""
    }

    /// `brand`: some addresses are another page for each side.
    static func route(_ url: String?, brand: Bool) -> AppRoute? {
        guard let url, let link = URLComponents(string: url) else { return nil }
        // Until 0.19.0 what happened was a tab of the Inbox.
        if link.path == "/notifications" || url.contains("tab=updates") { return .notifications }
        let parts = link.path.split(separator: "/").map(String.init)
        guard let first = parts.first else { return nil }
        guard parts.count > 1 else {
            switch first {
            case "scan": return brand ? .scan : nil
            case "club": return brand ? .club : nil
            // A section of the app (older notifications link to a list, such as
            // /inbox), never a member called "inbox".
            default: return sections.contains(first) ? nil : .profile(first)
            }
        }
        let second = parts[1]
        switch first {
        case "bookings", "requests": return second == "past" ? .pastBookings : .booking(second)
        case "past": return .past(second)
        // Our team's conversations begin with a T.
        case "inbox": return second.hasPrefix("T") ? .supportTicket(second) : .thread(second)
        case "discover", "explore": return .invitation(second)
        case "invitations": return second == "new" || !brand ? nil : parts.last == "edit" ? .editInvitation(second) : .houseInvitation(second)
        case "me": return page(second, parts.count > 2 ? parts[2] : nil, link.queryItems?.first { $0.name == "show" }?.value)
        case "settings": return second == "plan" ? .plan : second == "privacy" ? .privacy : .appSettings
        case "house": return second == "locations" ? .locations : second == "team" ? .team : second == "content" && brand ? .content(link.queryItems?.first { $0.name == "invitation" }?.value) : nil
        default: return nil
        }
    }

    private static func page(_ name: String, _ code: String?, _ block: String?) -> AppRoute? {
        switch name {
        case "support": return code.map { .supportTicket($0) } ?? .support
        case "account": return block.map { .accountAt($0) } ?? .account
        case "about": return .about
        case "card": return .cardSettings
        case "leave": return .leave
        default: return nil
        }
    }
}

/// Behind the bell on Home (the web's /notifications, user decision 2026-12-30):
/// what waits for an answer first, until it is done, with the button that leads
/// there; then what happened. Never a message: those are in the Inbox. Opening the
/// page counts as seeing it.
struct NotificationsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Environment(\.openRoute) private var openRoute
    @State private var list: ActivityList?
    /// What was new when the page opened keeps its dot while one looks at it.
    @State private var fresh: Set<String> = []
    @State private var failure: String?

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 28) {
                if let failure { FormMessage(failure) }
                if let list {
                    let waiting = list.waiting ?? []
                    if waiting.isEmpty, list.data.isEmpty {
                        EmptyList(systemImage: "bell", title: tr("Nothing yet"), message: tr("Requests, bookings and reminders show up here."))
                    }
                    if !waiting.isEmpty { part { waits(waiting) } }
                    if !list.data.isEmpty { part { earlier(list.data, alone: waiting.isEmpty) } }
                } else if failure == nil {
                    LoadingRows(6, lead: .round, title: 110)
                }
            }
            .padding(.horizontal, 20)
            .padding(.top, 12)
            .padding(.bottom, 32)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("Notifications"))
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) {
                Button { openRoute(.appSettings) } label: { Image(systemName: "gearshape") }
                    .accessibilityLabel(tr("Choose what you hear about"))
            }
        }
        .refreshable { await load() }
        // Back from what one answered: it no longer waits.
        .onAppear { Task { await load() } }
    }

    private func waits(_ waiting: [ActivityList.Waiting]) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(tr("Waiting for you"))
            RaisedRows(items: waiting) { item in
                ActivityLine(title: item.title, detail: item.detail, isNew: fresh.contains(item.code)) {
                    Avatar(name: item.name, imageURL: item.imageUrl.url, size: 48, elite: item.elite == true)
                } below: {
                    if let route = ActivityAPI.route(item.url, brand: session.shown?.isBrand == true) { answer(item, route, first: item.id == waiting.first?.id) }
                }
            }
        }
    }

    @ViewBuilder
    private func answer(_ item: ActivityList.Waiting, _ route: AppRoute, first: Bool) -> some View {
        let button = Button(item.button) { openRoute(route) }.accessibilityLabel("\(item.button): \(item.title)")
        if first { button.buttonStyle(.primaryCompact) } else { button.buttonStyle(.secondaryCompact) }
    }

    private func earlier(_ items: [ActivityList.Item], alone: Bool) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            if !alone { SectionTitle(tr("Earlier")) }
            RaisedRows(items: items) { item in
                if let route = ActivityAPI.route(item.url, brand: session.shown?.isBrand == true) {
                    Button { openRoute(route) } label: { row(item) }.buttonStyle(.plain)
                } else {
                    row(item)
                }
            }
        }
    }

    private func row(_ item: ActivityList.Item) -> some View {
        // The name first, then what happened (user decision 2026-12-19).
        let title: String = [item.headline ?? item.title, item.action].compactMap { $0 }.filter { !$0.isEmpty }.joined(separator: " ")
        let detail: String = [item.body, InboxText.when(item.createdAt)].compactMap { $0 }.filter { !$0.isEmpty }.joined(separator: " · ")
        return ActivityLine(title: title, detail: detail, isNew: fresh.contains("\(item.id)")) {
            if item.subject != nil || item.imageUrl != nil {
                Avatar(name: item.subject?.name ?? item.title, imageURL: item.imageUrl.url, size: 48, elite: item.subject?.elite == true)
            } else {
                Image(systemName: Self.icon(item.type))
                    .font(.title3)
                    .foregroundStyle(theme.accent)
                    .frame(width: 48, height: 48)
                    .background(theme.surfaceRaised, in: Circle())
                    .accessibilityHidden(true)
            }
        } below: {
            EmptyView()
        }
        .accessibilityElement(children: .combine)
    }

    /// What a notification about nobody is about.
    private static func icon(_ type: String) -> String {
        func has(_ words: String...) -> Bool { words.contains { type.contains($0) } }
        if has("rated", "rating") { return "star" }
        if has("deliver") { return "camera" }
        if has("support") { return "bubble.left.and.text.bubble.right" }
        if has("remind", "today", "date", "schedul") { return "calendar" }
        if has("invitation", "gift") { return "gift" }
        if has("plan") { return "creditcard" }
        return "bell"
    }

    private func load() async {
        do {
            let loaded = try await ActivityAPI.list(session)
            fresh.formUnion((loaded.waiting ?? []).filter(\.new).map(\.code))
            fresh.formUnion(loaded.data.filter { !$0.read }.map { "\($0.id)" })
            list = loaded
            failure = nil
            guard loaded.unread > 0 else { return }
            await ActivityAPI.markAllRead(session)
            await InboxBadge.shown?.refresh(session)
        } catch is CancellationError {
        } catch {
            session.handle(error)
            if list == nil { failure = error.localizedDescription }
        }
    }
}

/// Rows below each other on one raised surface, a line between them.
struct RaisedRows<Item: Identifiable, Row: View>: View {
    @Environment(\.theme) private var theme
    let items: [Item]
    /// Where the line begins.
    var inset: CGFloat = 78
    @ViewBuilder let row: (Item) -> Row

    var body: some View {
        VStack(spacing: 0) {
            ForEach(items) { item in
                if item.id != items.first?.id { Divider().overlay(theme.border).padding(.leading, inset) }
                row(item)
            }
        }
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }
}

/// Photo or sign, what happened, what about, and a dot while it is new.
private struct ActivityLine<Sign: View, Below: View>: View {
    @Environment(\.theme) private var theme
    let title: String
    let detail: String
    let isNew: Bool
    @ViewBuilder let sign: Sign
    @ViewBuilder let below: Below

    var body: some View {
        HStack(alignment: .top, spacing: 14) {
            sign
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .top, spacing: 10) {
                    Text(title)
                        .font(.headline)
                        .foregroundStyle(theme.fg)
                        .multilineTextAlignment(.leading)
                        .lineLimit(2)
                        .frame(maxWidth: .infinity, alignment: .leading)
                    if isNew { Circle().fill(theme.badge).frame(width: 10, height: 10).padding(.top, 6).accessibilityLabel(tr("New")) }
                }
                if !detail.isEmpty {
                    Text(detail).font(.subheadline).foregroundStyle(theme.fgMuted).multilineTextAlignment(.leading).lineLimit(2)
                }
                below.padding(.top, 6)
            }
        }
        .padding(16)
        .contentShape(Rectangle())
    }
}
