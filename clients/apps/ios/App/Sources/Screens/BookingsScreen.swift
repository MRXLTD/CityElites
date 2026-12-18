import DesignSystem
import SwiftUI

/// The creator's bookings (the web's /bookings): Upcoming, Requests, Delivery
/// and Past, with counts; a booking opens its page.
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
    @State private var scope: Scope = LaunchOptions.bookingsScope
    @State private var items: [Booking]?
    @State private var counts: BookingCounts?
    @State private var failure: String?
    @State private var path: [AppRoute] = LaunchOptions.openBooking.map { [.booking($0)] } ?? []

    var body: some View {
        NavigationStack(path: $path) {
            PageScrollView {
                VStack(spacing: 12) {
                    Picker("Bookings", selection: $scope) {
                        ForEach(Scope.allCases) { Text(label(for: $0)).tag($0) }
                    }
                    .pickerStyle(.segmented)
                    .padding(.bottom, 12)

                    if let failure {
                        FormMessage(failure)
                    }
                    if let items {
                        if items.isEmpty {
                            EmptyList(
                                systemImage: "calendar",
                                title: "Nothing in \(scope.label.lowercased())",
                                message: "Your bookings appear here as they move along."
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
                    } else if failure == nil {
                        ProgressView().padding(.top, 40)
                    }
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 32)
            }
            .background(theme.bg)
            .navigationTitle("Bookings")
            .appRoutes(showsCard: $showsCard)
            .refreshable { await load() }
            .onAppear { Task { await load() } }
            .onChange(of: scope) {
                items = nil
                Task { await load() }
            }
        }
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
            guard wanted == scope else { return }
            items = loaded
            counts = loadedCounts
            failure = nil
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

/// One booking in a list, laid out like an Inbox row (user decision
/// 2026-12-18): the brand's photo, its name in bold with the status on the
/// right, then the invitation and the date.
struct BookingRow: View {
    @Environment(\.theme) private var theme
    let booking: Booking

    var body: some View {
        HStack(spacing: 14) {
            Avatar(name: booking.brand.name, imageURL: booking.brand.imageUrl.flatMap(URL.init(string:)), size: 56)
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .center) {
                    Text(booking.brand.name)
                        .font(.headline)
                        .foregroundStyle(theme.fg)
                        .lineLimit(1)
                    Spacer(minLength: 8)
                    if booking.showsCard {
                        Pill("Show card", tone: .accent)
                    } else {
                        Pill(BookingText.status(booking.status), tone: BookingText.tone(booking.status))
                    }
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
        }
        .frame(maxWidth: .infinity)
        .padding(.vertical, 48)
    }
}
