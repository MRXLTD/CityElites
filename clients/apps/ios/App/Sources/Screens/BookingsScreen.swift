import DesignSystem
import SwiftUI

/// The bookings (the web's /bookings, a brand's /requests): Upcoming, Requests,
/// Delivery and Past, with counts; a booking opens its page. A brand's list
/// starts with Requests and shows the creators.
struct BookingsScreen: View {
    enum Scope: String, CaseIterable, Identifiable {
        case upcoming, requests, delivery, past
        var id: String { rawValue }

        var label: String {
            switch self {
            case .upcoming: return "Upcoming"
            case .requests: return "Requests"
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
            GeometryReader { geo in
                VStack(spacing: 0) {
                    TabSlider(
                        "Bookings",
                        selection: Binding(get: { scope }, set: { new in withAnimation(.snappy) { scope = new } }),
                        options: scopes.map { (value: $0, label: label(for: $0)) }
                    )
                    .padding(.horizontal, 20)
                    // The same top margin as Me (user decision 2026-12-19).
                    .padding(.top, 26)
                    .padding(.bottom, 12)

                    // Swipe the list itself to the next one, the slider follows
                    // (user decision 2026-12-23).
                    TabView(selection: $scope) {
                        ForEach(scopes) { page in
                            list(page, bottom: geo.safeAreaInsets.bottom)
                                .accessibilityHidden(page != scope)
                                .tag(page)
                        }
                    }
                    .tabViewStyle(.page(indexDisplayMode: .never))
                    .ignoresSafeArea(.container, edges: .bottom)
                }
            }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard)
            .onAppear { Task { await load() } }
            .onChange(of: scope) {
                failure = nil
                Task { await load() }
            }
        }
    }

    /// One list; `bottom` keeps its last row clear of the tab bar.
    private func list(_ page: Scope, bottom: CGFloat) -> some View {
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
                            message: page == .upcoming && !forBrand ? "Find an invitation you like and request a spot." : forBrand ? "Creators’ requests and bookings appear here as they move along." : "Your bookings appear here as they move along.",
                            action: page == .upcoming && !forBrand ? ("Browse invitations", browse) : nil
                        )
                    }
                    // Rows like the Inbox's, divided by hairlines (user decision 2026-12-18).
                    VStack(spacing: 0) {
                        ForEach(items) { booking in
                            NavigationLink(value: AppRoute.booking(booking.code)) {
                                BookingRow(booking: booking)
                            }
                            .buttonStyle(.plain)
                            if booking.id != items.last?.id {
                                Divider().overlay(theme.border).padding(.leading, 70)
                            }
                        }
                    }
                } else if page != scope || failure == nil {
                    ProgressView().padding(.top, 40)
                }
            }
            .frame(maxWidth: .infinity)
            .padding(.horizontal, 20)
            .padding(.top, 12)
            .padding(.bottom, bottom + 32)
        }
        .refreshable { await load() }
    }

    private var scopes: [Scope] { forBrand ? [.requests, .upcoming, .delivery, .past] : Scope.allCases }

    private func emptyTitle(_ page: Scope) -> String {
        if page == .upcoming { return "Nothing booked yet" }
        return forBrand && page == .requests ? "No requests waiting" : "Nothing in \(page.label.lowercased())"
    }

    /// "Upcoming 2": the web's count bubble, in the segment's own text.
    private func label(for scope: Scope) -> String {
        let count: Int? = switch scope {
        case .upcoming: counts?.upcoming
        case .requests: counts?.requests
        case .delivery: counts?.delivery
        case .past: nil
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
            if wanted == scope { failure = (error as? APIError)?.message ?? error.localizedDescription }
            return
        }
        // The other lists quietly, once, so they are there when swiped to.
        for other in scopes where lists[other] == nil {
            guard let loaded = try? await BookingsAPI.list(other.rawValue, session: session) else { continue }
            if lists[other] == nil { lists[other] = loaded }
        }
    }
}

/// One booking in a list, laid out like an Inbox row (user decision
/// 2026-12-18): the other side's photo, its name in bold with the status on the
/// right, then the invitation and the date.
struct BookingRow: View {
    @Environment(\.theme) private var theme
    let booking: Booking

    var body: some View {
        HStack(spacing: 14) {
            Avatar(name: booking.otherName, imageURL: booking.otherImage, size: 56)
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .center) {
                    Text(booking.otherName)
                        .font(.headline)
                        .foregroundStyle(theme.fg)
                        .lineLimit(1)
                    Spacer(minLength: 8)
                    // A confirmed booking says so in green, like Completed (user decision 2026-12-18).
                    Pill(BookingText.status(booking.status), tone: BookingText.tone(booking.status))
                }
                Text(booking.offer.title)
                    .font(.subheadline)
                    .foregroundStyle(theme.fg)
                    .lineLimit(1)
                Text(booking.when)
                    .font(.subheadline)
                    .foregroundStyle(theme.fgMuted)
                    .lineLimit(1)
            }
            Image(systemName: "chevron.right")
                .font(.footnote.weight(.semibold))
                .foregroundStyle(theme.fgSubtle)
        }
        .padding(.vertical, 12)
        .contentShape(Rectangle())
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
