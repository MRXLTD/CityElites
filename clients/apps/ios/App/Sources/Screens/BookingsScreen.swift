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
    @State private var counts: BookingCounts?
    @State private var failure: String?
    @State private var path: [AppRoute] = LaunchOptions.openBooking.map { [.booking($0)] } ?? []

    var body: some View {
        NavigationStack(path: $path) {
            TabPages("Bookings", title: title, selection: $scope, options: scopes.map { (value: $0, label: label(for: $0)) }) {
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
                    // Cards with the invitation's photo, as in the original app (user decision 2026-12-25).
                    LazyVGrid(columns: ProfileScreen.grid, alignment: .leading, spacing: 22) {
                        ForEach(items) { booking in
                            NavigationLink(value: AppRoute.booking(booking.code)) { BookingCard(booking: booking) }
                                .buttonStyle(.plain)
                        }
                    }
                } else if page != scope || failure == nil {
                    ProgressView().padding(.top, 40)
                }
            }
            .frame(maxWidth: .infinity)
            .padding(.horizontal, 20)
            .padding(.bottom, 32)
        }
        .refreshable { await load() }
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

    /// "Upcoming 2": the web's count bubble, in the segment's own text.
    private func label(for scope: Scope) -> String {
        let count: Int? = switch scope {
        case .upcoming: counts?.upcoming
        case .requests: counts?.requests
        case .sent: nil
        case .delivery: counts?.delivery
        // A brand's Past begins with the content waiting for its approval.
        case .past: forBrand ? counts?.toApprove : nil
        }
        guard let count, count > 0 else { return scope.label }
        return "\(scope.label) \(count)"
    }

    private func load() async {
        let wanted = scope
        do {
            async let list = BookingsAPI.list(wanted.rawValue, session: session)
            async let numbers = BookingsAPI.counts(session: session)
            let (loaded, loadedCounts) = try await (list, numbers)
            lists[wanted] = loaded
            counts = loadedCounts
            if wanted == scope { failure = nil }
        } catch {
            session.handle(error)
            if wanted == scope { failure = error.localizedDescription }
            return
        }
        // The other lists quietly, once, so they are there when swiped to.
        for other in scopes where lists[other] == nil {
            guard let loaded = try? await BookingsAPI.list(other.rawValue, session: session) else { continue }
            if lists[other] == nil { lists[other] = loaded }
        }
    }
}

/// One booking in a list: the invitation's photo with the status and the other
/// side on it, then its name (a brand sees the creator's), and the date. The
/// cover only: a card that swipes its own photos would take the list's swipe.
struct BookingCard: View {
    let booking: Booking

    var body: some View {
        PhotoCard(
            title: booking.isBrandSide ? booking.otherName : booking.offer.title,
            subtitle: booking.isBrandSide ? booking.offer.title : booking.brand.name,
            detail: booking.when,
            // A confirmed booking says so in green, like Completed (user decision 2026-12-18).
            tag: BookingText.status(booking.status),
            tone: BookingText.tone(booking.status),
            person: Avatar(name: booking.otherName, imageURL: booking.otherImage, size: 34, elite: booking.otherIsElite),
            seed: booking.id,
            images: Array(booking.offer.imageURLs.prefix(1)),
            compact: true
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
                .foregroundStyle(theme.fgMuted)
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
