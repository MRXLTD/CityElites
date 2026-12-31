import DesignSystem
import SwiftUI

/// What a button below a card opens on the booking's page.
enum BookingStep: String, Hashable { case deliver, delivery, rate }

/// The bookings (the web's /bookings, a brand's /requests), the same three lists on
/// both sides: Now, Upcoming and Requests; what is over is behind the round button
/// (user decisions 2026-12-30). It opens on what is going on, and on what is ahead
/// while there is nothing.
struct BookingsScreen: View {
    enum Scope: String, CaseIterable, Identifiable {
        case now, upcoming, requests
        /// Not a tab: Home's "Completed" opens the page of what is over.
        case past
        var id: String { rawValue }

        var label: String {
            switch self {
            case .now: return tr("Now")
            case .upcoming: return tr("Upcoming")
            case .requests: return tr("Requests")
            case .past: return tr("Past")
            }
        }
    }

    /// Whose requests.
    private enum Whose: String { case all, incoming, sent }
    private static let tabs: [Scope] = [.now, .upcoming, .requests]

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    /// Held by RootView, so Home's tiles can open a list; nil: whatever is going on.
    @Binding var scope: Scope?
    /// "Browse invitations" when Upcoming is empty: opens Discover.
    var browse: () -> Void = {}
    var forBrand = false
    /// Each list as last loaded, so a swipe lands on cards, not on their placeholders.
    @State private var lists: [Scope: [Booking]] = [:]
    /// The lists with more than what is loaded.
    @State private var hasMore: Set<Scope> = []
    @State private var isLoadingMore = false
    @State private var counts: BookingCounts?
    @State private var failure: String?
    @State private var whose = Whose.all
    @State private var path: [AppRoute] = LaunchOptions.openBooking.map { [.booking($0)] } ?? []

    private var tab: Binding<Scope> {
        Binding(get: { scope.flatMap { Self.tabs.contains($0) ? $0 : nil } ?? .upcoming }, set: { scope = $0 })
    }

    var body: some View {
        NavigationStack(path: $path) {
            TabPages(tr("Bookings"), title: tab.wrappedValue.label, selection: tab, options: Self.tabs.map { (value: $0, label: $0.label) }, counts: waiting, alerts: [.requests]) {
                HStack(spacing: 10) {
                    if forBrand {
                        GlassIconButton(tr("Scan a card"), systemImage: "qrcode.viewfinder", accent: true) { path.append(.scan) }
                    }
                    GlassIconButton(tr("Past"), systemImage: "clock.arrow.circlepath") { path.append(.pastBookings) }
                }
            } page: { page in
                list(page)
            }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard, path: $path)
            .onAppear {
                if scope == .past {
                    scope = nil
                    path = [.completedBookings]
                }
                Task { await load() }
            }
            .onChange(of: scope) {
                failure = nil
                Task { await load() }
            }
        }
    }

    private func list(_ page: Scope) -> some View {
        PageScrollView {
            VStack(spacing: 12) {
                if page == .requests { choice }
                if page == tab.wrappedValue, let failure { FormMessage(failure) }
                if let items = shown(page) {
                    if items.isEmpty { empty(page) }
                    BookingList(items: items, scope: page.rawValue, forBrand: forBrand, card: { showsCard = true })
                    if hasMore.contains(page) {
                        Button(tr("Show more")) { Task { await more(page) } }
                            .buttonStyle(.secondary)
                            .disabled(isLoadingMore)
                            .padding(.top, 12)
                    }
                } else if page != tab.wrappedValue || failure == nil {
                    LoadingCards()
                }
            }
            .frame(maxWidth: .infinity)
            .padding(.horizontal, 20)
            .padding(.top, 10)
            .padding(.bottom, 32)
        }
        .refreshable { await load() }
    }

    /// All of them under Incoming and Sent, or one kind alone (user decision 2026-12-30).
    private var choice: some View {
        FilterChips(tr("Whose requests"), selection: $whose, options: [(value: Whose.all, label: tr("All")), (value: .incoming, label: tr("Incoming")), (value: .sent, label: tr("Sent"))])
            .padding(.horizontal, -20)
    }

    private func shown(_ page: Scope) -> [Booking]? {
        guard let items = lists[page] else { return nil }
        guard page == .requests, whose != .all else { return items }
        return items.filter { (($0.initiatedBy == "brand") == $0.isBrandSide) == (whose == .sent) }
    }

    @ViewBuilder
    private func empty(_ page: Scope) -> some View {
        switch page {
        case .upcoming where !forBrand:
            EmptyList(systemImage: "calendar", title: tr("Nothing booked yet"), message: tr("Find an invitation and request a spot."), action: (tr("Browse invitations"), browse))
        case .now:
            EmptyList(systemImage: "calendar", title: tr("Nothing going on right now"), message: tr("A booking appears here on its day and stays until it’s completed and rated."))
        case .requests:
            EmptyList(systemImage: "calendar", title: whose == .all ? tr("No requests") : whose == .sent ? tr("No sent requests") : tr("No incoming requests"), message: tr("Your bookings appear here as they move along."))
        default:
            EmptyList(systemImage: "calendar", title: tr("Nothing upcoming"), message: tr("Your bookings appear here as they move along."))
        }
    }

    /// The bubbles beside the tabs' names; that of Requests is red and counts what this member has to answer.
    private var waiting: [Scope: Int] {
        guard let counts else { return [:] }
        return [.now: counts.now, .upcoming: counts.upcoming, .requests: counts.toAnswer]
    }

    private func load() async {
        do {
            if counts == nil || scope == nil {
                counts = try await BookingsAPI.counts(session: session)
                if scope == nil {
                    scope = (counts?.now ?? 0) > 0 ? .now : .upcoming
                    return
                }
            }
            let wanted = tab.wrappedValue
            show(try await fetch(wanted, 1), in: wanted)
            counts = try await BookingsAPI.counts(session: session)
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
            return
        }
        // The other lists quietly, once, so they are there when swiped to.
        for other in Self.tabs where lists[other] == nil {
            guard let loaded = try? await fetch(other, 1) else { continue }
            if lists[other] == nil { show(loaded, in: other) }
        }
    }

    /// A brand's own invitations are a list of their own on the server; a creator has both in one.
    private func fetch(_ scope: Scope, _ number: Int) async throws -> Page<Booking> {
        let first = try await BookingsAPI.page(scope.rawValue, number, session: session)
        guard scope == .requests, forBrand else { return first }
        let sent = try await BookingsAPI.page("sent", number, session: session)
        return Page(data: first.data + sent.data, meta: .init(total: (first.meta?.total ?? first.data.count) + (sent.meta?.total ?? sent.data.count)))
    }

    private func show(_ first: Page<Booking>, in scope: Scope) {
        lists[scope] = first.data
        if first.data.count < first.meta?.total ?? 0 { hasMore.insert(scope) } else { hasMore.remove(scope) }
    }

    /// The next fifty, below what is there.
    private func more(_ scope: Scope) async {
        guard !isLoadingMore, let shown = lists[scope] else { return }
        isLoadingMore = true
        defer { isLoadingMore = false }
        do {
            let next = try await fetch(scope, shown.count / 50 + 1)
            let known = Set(shown.map(\.id))
            let all = shown + next.data.filter { !known.contains($0.id) }
            lists[scope] = all
            if next.data.isEmpty || all.count >= next.meta?.total ?? 0 { hasMore.remove(scope) }
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Bookings as cards under their headings; what is going on has its next step as a
/// button below it (user decisions 2026-12-30; the web's `BookingCards`).
struct BookingList: View {
    @Environment(\.theme) private var theme
    @Environment(\.openRoute) private var openRoute
    let items: [Booking]
    let scope: String
    let forBrand: Bool
    var card: () -> Void = {}

    var body: some View {
        LazyVStack(spacing: 14) {
            ForEach(BookingGroup.of(items, scope: scope, forBrand: forBrand)) { group in
                Section {
                    ForEach(group.items) { booking in one(booking, group) }
                } header: {
                    if let title = group.title { heading(title, group.note) }
                }
            }
        }
    }

    private func one(_ booking: Booking, _ group: BookingGroup) -> some View {
        VStack(spacing: 10) {
            NavigationLink(value: AppRoute.booking(booking.code)) {
                BookingCard(booking: booking, scope: scope, underItsDay: scope == "upcoming" && group.title != nil)
            }
            .buttonStyle(.plain)
            if scope == "now" { steps(booking) }
        }
        .padding(.bottom, scope == "now" ? 6 : 0)
    }

    /// Over the bookings of one day, or of those that stand the same.
    private func heading(_ title: String, _ note: String?) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 12) {
            SectionTitle(title)
            Spacer(minLength: 0)
            if let note { Text(note).font(.subheadline).monospacedDigit().foregroundStyle(theme.fgMuted).fixedSize() }
        }
        .padding(.top, 10)
    }

    @ViewBuilder
    private func steps(_ c: Booking) -> some View {
        let step: NextStep? = NextStep(c)
        let talks: Bool = c.stage == "happening"
        if step != nil || talks {
            HStack(spacing: 10) {
                if let step {
                    if step.isMain {
                        button(step, c).buttonStyle(.primaryCompact)
                    } else {
                        button(step, c).buttonStyle(.secondaryCompact)
                    }
                }
                if talks {
                    NavigationLink(value: AppRoute.thread(c.code)) { Text(tr("Conversation")).frame(maxWidth: .infinity) }
                        .buttonStyle(.secondaryCompact)
                        .accessibilityLabel(tr("Conversation, \(c.isBrandSide ? c.creatorName : c.offer.title)"))
                }
            }
        }
    }

    private func button(_ step: NextStep, _ c: Booking) -> some View {
        Button {
            switch step.kind {
            case .card: card()
            case .open: openRoute(.booking(c.code))
            case .show(let what): openRoute(.bookingStep(c.code, what))
            }
        } label: {
            Text(step.words).lineLimit(1).minimumScaleFactor(0.8).frame(maxWidth: .infinity)
        }
        .accessibilityLabel("\(step.words), \(c.isBrandSide ? c.creatorName : c.offer.title)")
    }
}

/// What a booking that is going on waits for.
struct NextStep {
    enum Kind { case card, open, show(BookingStep) }
    let kind: Kind
    let words: String
    var isMain = true

    init?(_ c: Booking) {
        if c.can("deliver") {
            (kind, words) = (.show(.deliver), c.changes?.open == true ? tr("Resubmit delivery") : tr("Deliver content"))
        } else if c.can("pass") {
            (kind, words) = (.card, tr("Open card"))
        } else if c.isBrandSide, c.status == "delivered" {
            (kind, words) = (.show(.delivery), tr("View delivery"))
        } else if c.can("rate") {
            (kind, words, isMain) = (.show(.rate), tr("Rate your collaboration"), false)
        } else if ["arrived", "object", "give_address", "gift_sent", "received", "close_undelivered"].contains(where: c.can) {
            (kind, words) = (.open, c.stage == "arrival" ? tr("Answer") : tr("Next step"))
        } else {
            return nil
        }
    }
}

/// One booking in a list: the invitation's photo with the status on it, like every
/// other card (user decision 2026-12-30), then what it is (a brand sees the creator's name) and the date.
struct BookingCard: View {
    let booking: Booking
    var scope = "upcoming"
    /// Its day stands above it: the time is enough.
    var underItsDay = false

    var body: some View {
        PhotoCard(
            .large,
            eyebrow: booking.isBrandSide ? booking.offer.title : booking.brand.name,
            title: booking.isBrandSide ? booking.otherName : booking.offer.title,
            facts: [line].compactMap { $0 },
            tag: PhotoTag(BookingText.status(booking.status), tone: BookingText.tone(booking.status)),
            seed: booking.id,
            images: Array(booking.offer.imageURLs.prefix(1)),
            // Called off: its photo has no colour (user decision 2026-12-31).
            muted: booking.status == "cancelled"
        )
    }

    private var line: PhotoCard.Fact? {
        if scope == "now", let stands { return stands }
        guard booking.slot != nil else { return booking.gift.map { .init($0.label, systemImage: "gift") } }
        return underItsDay ? .init(booking.time, systemImage: "clock") : .init(booking.when, systemImage: "calendar")
    }

    /// What there is to know about a booking that is going on.
    private var stands: PhotoCard.Fact? {
        let c = booking
        switch c.stage {
        case "gift": return c.gift.map { .init($0.label, systemImage: "gift") }
        case "happening":
            if let at = c.checkedInAt.flatMap(BookingText.parse) { return .init(tr("Checked in at \(BookingText.time(at))"), systemImage: "clock") }
            return c.slot == nil ? nil : .init(c.time, systemImage: "clock")
        case "delivery":
            if let at = c.deliveredAt { return .init(tr("Delivered \(BookingText.day(at))"), systemImage: "paperplane") }
            guard c.deliverFlexible != true, let by = c.deliverBy else { return nil }
            return .init(c.isBrandSide ? tr("Content due by \(BookingText.day(by))") : tr("Deliver by \(BookingText.day(by))"), systemImage: "paperplane")
        case "completed": return c.rating.closesAt.map { .init(tr("Rate it until \(BookingText.day($0))"), systemImage: "checkmark.seal") }
        default: return nil
        }
    }
}

/// What is over, behind the round button of Bookings (user decision 2026-12-30):
/// everything under how it ended, or one kind alone.
struct PastScreen: View {
    private static let kinds = ["completed", "cancelled", "declined", "no_show", "expired"]

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var kind = ""
    @State private var items: [Booking]?
    @State private var total = 0
    @State private var isLoadingMore = false
    @State private var failure: String?

    /// Empty: every kind.
    init(kind: String = "") { _kind = State(initialValue: kind) }

    var body: some View {
        PageScrollView {
            VStack(spacing: 14) {
                FilterChips(tr("How it ended"), selection: $kind, options: [(value: "", label: tr("All"))] + Self.kinds.map { (value: $0, label: BookingText.status($0)) })
                    .padding(.horizontal, -20)
                if let failure { FormMessage(failure) }
                if let items {
                    if items.isEmpty { EmptyList(systemImage: "clock.arrow.circlepath", title: kind.isEmpty ? tr("Nothing here yet") : tr("None like this"), message: kind.isEmpty ? tr("Your bookings appear here as they move along.") : "") }
                    BookingList(items: items, scope: "past", forBrand: session.me?.isBrand == true)
                    if items.count < total {
                        Button(tr("Show more")) { Task { await more() } }.buttonStyle(.secondary).disabled(isLoadingMore).padding(.top, 12)
                    }
                } else if failure == nil {
                    LoadingCards()
                }
            }
            .padding(.horizontal, 20)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("Past"))
        .navigationBarTitleDisplayMode(.inline)
        .refreshable { await load() }
        .task(id: kind) { await load() }
    }

    private func load() async {
        let wanted = kind
        do {
            let page = try await BookingsAPI.page("past", 1, status: wanted, session: session)
            guard wanted == kind else { return }
            (items, total, failure) = (page.data, page.meta?.total ?? page.data.count, nil)
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func more() async {
        guard let shown = items else { return }
        isLoadingMore = true
        defer { isLoadingMore = false }
        do {
            let next = try await BookingsAPI.page("past", shown.count / 50 + 1, status: kind, session: session)
            let known = Set(shown.map(\.id))
            items = shown + next.data.filter { !known.contains($0.id) }
            if next.data.isEmpty { total = items?.count ?? 0 }
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// An empty list: an icon, what is missing, and what will appear.
struct EmptyList: View {
    @Environment(\.theme) private var theme
    let systemImage: String
    let title: String
    let message: String
    var action: (title: String, run: () -> Void)?

    var body: some View {
        VStack(spacing: 12) {
            Image(systemName: systemImage)
                .font(.system(size: 32, weight: .light))
                .foregroundStyle(systemImage == "heart" ? theme.badge : theme.fgMuted)
            Text(title)
                .displayFont(22, relativeTo: .title3)
                .foregroundStyle(theme.fg)
            if !message.isEmpty {
                Text(message)
                    .font(.subheadline)
                    .multilineTextAlignment(.center)
                    .foregroundStyle(theme.fgMuted)
            }
            if let action {
                Button(action.title, action: action.run)
                    .buttonStyle(.primary)
                    .padding(.top, 8)
            }
        }
        .frame(maxWidth: .infinity)
        .padding(.vertical, 48)
    }
}
