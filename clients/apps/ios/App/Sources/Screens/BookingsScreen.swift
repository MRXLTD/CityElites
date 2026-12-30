import DesignSystem
import SwiftUI

/// The bookings (the web's /bookings, a brand's /requests): Upcoming, Requests,
/// Delivery and Past, with counts; a booking opens its page. A brand's page has
/// Sent instead of Delivery: what follows the visit is in its Past (user
/// decision 2026-12-25). It opens on Requests and shows the creators.
struct BookingsScreen: View {
    enum Scope: String, CaseIterable, Identifiable {
        case upcoming, requests, sent, delivery, past
        var id: String { rawValue }

        var label: String {
            switch self {
            case .upcoming: return "Upcoming"
            case .requests: return "Requests"
            case .sent: return "Sent"
            case .delivery: return "Delivery"
            case .past: return "Past"
            }
        }
    }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    /// Held by RootView, so Home's tiles can open a list.
    @Binding var scope: Scope
    /// "Browse invitations" when Upcoming is empty: opens Discover.
    var browse: () -> Void = {}
    var forBrand = false
    /// Each list as last loaded, so a swipe lands on rows, not on a spinner.
    @State private var lists: [Scope: [Booking]] = [:]
    /// The lists with more than what is loaded.
    @State private var hasMore: Set<Scope> = []
    @State private var isLoadingMore = false
    @State private var counts: BookingCounts?
    @State private var failure: String?
    @State private var path: [AppRoute] = LaunchOptions.openBooking.map { [.booking($0)] } ?? []

    var body: some View {
        NavigationStack(path: $path) {
            TabPages("Bookings", title: title, selection: $scope, options: scopes.map { (value: $0, label: $0.label) }, counts: waiting) {
                if forBrand {
                    GlassIconButton("Scan a card", systemImage: "qrcode.viewfinder", accent: true) { path.append(.scan) }
                }
            } page: { page in
                list(page)
            }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard, path: $path)
            .onAppear { Task { await load() } }
            .onChange(of: scope) {
                failure = nil
                Task { await load() }
            }
        }
    }

    private func list(_ page: Scope) -> some View {
        PageScrollView {
            VStack(spacing: 12) {
                if page == scope, let failure {
                    FormMessage(failure)
                }
                if let items = lists[page] {
                    if items.isEmpty {
                        EmptyList(
                            systemImage: "calendar",
                            title: emptyTitle(page),
                            message: page == .upcoming && !forBrand ? "Find an invitation and request a spot." : forBrand ? "Creators’ requests and bookings appear here as they move along." : "Your bookings appear here as they move along.",
                            action: page == .upcoming && !forBrand ? ("Browse invitations", browse) : nil
                        )
                    }
                    // The invitation's photo with everything on it (user decision 2026-12-30).
                    LazyVStack(spacing: 14) {
                        ForEach(BookingGroup.of(items, scope: page.rawValue, forBrand: forBrand)) { group in
                            Section {
                                ForEach(group.items) { booking in
                                    NavigationLink(value: AppRoute.booking(booking.code)) {
                                        BookingCard(booking: booking, underItsDay: page == .upcoming && group.title != nil)
                                    }
                                    .buttonStyle(.plain)
                                }
                            } header: {
                                if let title = group.title { heading(title, group.note) }
                            }
                        }
                    }
                    if hasMore.contains(page) {
                        Button("Show more") { Task { await more(page) } }
                            .buttonStyle(.secondary)
                            .disabled(isLoadingMore)
                            .padding(.top, 12)
                    }
                } else if page != scope || failure == nil {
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

    /// Over the bookings of one day, or of those that ended the same way.
    private func heading(_ title: String, _ note: String?) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 12) {
            SectionTitle(title)
            if let note { Text(note).font(.subheadline).monospacedDigit().foregroundStyle(theme.fgMuted).fixedSize() }
        }
        .padding(.top, 10)
    }

    private var scopes: [Scope] { forBrand ? [.upcoming, .requests, .sent, .past] : [.upcoming, .requests, .delivery, .past] }

    /// Follows the open list (user decision 2026-12-23).
    private var title: String {
        switch scope {
        case .upcoming: return "Upcoming bookings"
        case .requests: return "Requests"
        case .sent: return "Sent invitations"
        case .delivery: return "Delivery"
        case .past: return "Past bookings"
        }
    }

    private func emptyTitle(_ page: Scope) -> String {
        if page == .upcoming { return "Nothing booked yet" }
        if page == .sent { return "No invitations waiting" }
        return forBrand && page == .requests ? "No requests waiting" : "Nothing in \(page.label.lowercased())"
    }

    /// The bubbles beside the tabs' names. A brand's count what waits for it: requests,
    /// and the content its Past begins with.
    private var waiting: [Scope: Int] {
        guard let counts else { return [:] }
        if forBrand { return [.requests: counts.requests, .past: counts.toApprove ?? 0] }
        return [.upcoming: counts.upcoming, .requests: counts.requests, .delivery: counts.delivery]
    }

    private func load() async {
        let wanted = scope
        do {
            async let list = BookingsAPI.page(wanted.rawValue, 1, session: session)
            async let numbers = BookingsAPI.counts(session: session)
            let (loaded, loadedCounts) = try await (list, numbers)
            show(loaded, in: wanted)
            counts = loadedCounts
            if wanted == scope { failure = nil }
        } catch {
            session.handle(error)
            if wanted == scope { failure = error.localizedDescription }
            return
        }
        // The other lists quietly, once, so they are there when swiped to.
        for other in scopes where lists[other] == nil {
            guard let loaded = try? await BookingsAPI.page(other.rawValue, 1, session: session) else { continue }
            if lists[other] == nil { show(loaded, in: other) }
        }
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
            let next = try await BookingsAPI.page(scope.rawValue, shown.count / 50 + 1, session: session)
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

/// One booking in a list: the invitation's photo with the other side and the status
/// on it, then what it is (a brand sees the creator's name) and the date.
struct BookingCard: View {
    let booking: Booking
    /// Its day stands above it: the time is enough.
    var underItsDay = false

    var body: some View {
        PhotoCard(
            .large,
            eyebrow: booking.isBrandSide ? booking.offer.title : booking.brand.name,
            title: booking.isBrandSide ? booking.otherName : booking.offer.title,
            facts: [underItsDay ? .init(booking.time, systemImage: "clock") : .init(booking.when, systemImage: "calendar")],
            tag: PhotoTag(BookingText.status(booking.status), tone: BookingText.tone(booking.status)),
            person: Avatar(name: booking.otherName, imageURL: booking.otherImage, size: 40, elite: booking.otherIsElite),
            seed: booking.id,
            images: booking.offer.imageURLs
        )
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
            Text(message)
                .font(.subheadline)
                .multilineTextAlignment(.center)
                .foregroundStyle(theme.fgMuted)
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
