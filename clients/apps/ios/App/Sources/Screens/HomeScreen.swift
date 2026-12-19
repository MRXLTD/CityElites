import DesignSystem
import SwiftUI

/// The creator's Home (the web's dashboard): figures, the next booking (with
/// Show card and Show PIN on the visit day) and, in a preview, sample invitations.
struct HomeScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    /// A tile was tapped: a Bookings list, or nil for Discover.
    var open: (BookingsScreen.Scope?) -> Void = { _ in }

    @State private var counts: BookingCounts?
    @State private var completed: Int?
    @State private var eligible: Int?
    @State private var next: Booking?
    @State private var fresh: [Invitation] = []
    @State private var activity: ActivityList?
    /// Open invitations that are not new this week (those have their own row).
    @State private var openList: [Invitation] = []
    @State private var loaded = false

    private let columns = [GridItem(.flexible(), spacing: 10), GridItem(.flexible(), spacing: 10)]

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 28) {
                    LazyVGrid(columns: columns, spacing: 10) {
                        tile(figure(counts?.upcoming), "Upcoming") { open(.upcoming) }
                        tile(figure(counts?.requests), "Requests") { open(.requests) }
                        tile(figure(completed), "Completed") { open(.past) }
                        tile(figure(eligible), "Eligible now") { open(nil) }
                    }

                    VStack(alignment: .leading, spacing: 12) {
                        SectionTitle("Next booking")
                        if let next {
                            nextBooking(next)
                        } else if loaded {
                            Card {
                                EmptyList(systemImage: "calendar", title: "Nothing booked yet", message: "Find an invitation you like and request a spot.", action: ("Browse invitations", { open(nil) }))
                            }
                        } else {
                            ProgressView().frame(maxWidth: .infinity).padding(.vertical, 24)
                        }
                    }

                    if !fresh.isEmpty {
                        VStack(alignment: .leading, spacing: 12) {
                            SectionTitle("New for you this week")
                            Text(fresh.count == 1 ? "One invitation" : "\(fresh.count) invitations")
                                .font(.subheadline)
                                .foregroundStyle(theme.fgMuted)
                            ScrollView(.horizontal, showsIndicators: false) {
                                // Grid-sized cards: two in view, a third peeking.
                                HStack(alignment: .top, spacing: 12) {
                                    ForEach(fresh) { item in
                                        NavigationLink(value: AppRoute.invitation(item.code)) {
                                            InvitationCard(invitation: item, compact: true)
                                                .containerRelativeFrame(.horizontal, count: 9, span: 4, spacing: 12)
                                        }
                                        .buttonStyle(.plain)
                                    }
                                }
                            }
                            .scrollClipDisabled()
                        }
                    }

                    if !openList.isEmpty {
                        VStack(alignment: .leading, spacing: 12) {
                            HStack(alignment: .firstTextBaseline) {
                                SectionTitle("Open invitations")
                                Spacer()
                                Button("See all") { open(nil) }
                                    .font(.subheadline)
                                    .foregroundStyle(theme.accent)
                            }
                            ScrollView(.horizontal, showsIndicators: false) {
                                HStack(alignment: .top, spacing: 12) {
                                    ForEach(openList) { item in
                                        NavigationLink(value: AppRoute.invitation(item.code)) {
                                            InvitationCard(invitation: item, compact: true)
                                                .containerRelativeFrame(.horizontal, count: 9, span: 4, spacing: 12)
                                        }
                                        .buttonStyle(.plain)
                                    }
                                }
                            }
                            .scrollClipDisabled()
                        }
                    }
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 32)
            }
            .background(theme.bg)
            .navigationTitle(greeting)
            .appRoutes(showsCard: $showsCard)
            .toolbar {
                ToolbarItem(placement: .topBarTrailing) {
                    NavigationLink(value: AppRoute.activity) {
                        Image(systemName: (activity?.unread ?? 0) > 0 ? "bell.badge" : "bell")
                            .symbolRenderingMode(.palette)
                            .foregroundStyle(theme.accent, theme.fg)
                    }
                    .accessibilityLabel((activity?.unread ?? 0) > 0 ? "Activity, \(activity?.unread ?? 0) unread" : "Activity")
                }
                ToolbarItem(placement: .topBarTrailing) {
                    Button {
                        showsCard = true
                    } label: {
                        Image(systemName: "person.text.rectangle")
                    }
                    .accessibilityLabel("My Card")
                }
            }
            .refreshable { await load() }
            .onAppear { Task { await load() } }
        }
    }

    /// "Hello, Leo."
    private var greeting: String {
        let name = session.me?.displayName ?? Sample.member
        return "Hello, \(name.split(separator: " ").first.map(String.init) ?? name)"
    }

    private func figure(_ value: Int?) -> String {
        value.map(String.init) ?? "–"
    }

    @ViewBuilder
    private func nextBooking(_ c: Booking) -> some View {
        Card {
            VStack(alignment: .leading, spacing: 14) {
                NavigationLink(value: AppRoute.booking(c.code)) {
                    HStack(spacing: 12) {
                        Avatar(name: c.brand.name, imageURL: c.brand.imageUrl.flatMap(URL.init(string:)), size: 48)
                        VStack(alignment: .leading, spacing: 4) {
                            Text(c.offer.title)
                                .displayFont(20, relativeTo: .title3)
                                .foregroundStyle(theme.fg)
                                .lineLimit(2)
                            Text("\(c.brand.name) · \(c.when)")
                                .font(.subheadline)
                                .foregroundStyle(theme.fgMuted)
                        }
                        Spacer(minLength: 8)
                        Image(systemName: "chevron.right")
                            .font(.footnote.weight(.semibold))
                            .foregroundStyle(theme.fgSubtle)
                    }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)

                if c.showsCard {
                    Button {
                        showsCard = true
                    } label: {
                        Label("Show card", systemImage: "person.text.rectangle")
                    }
                    .buttonStyle(.primary)
                }
            }
        }
    }

    /// Home's small tiles (user decision 2026-12-18): each opens its list.
    private func tile(_ value: String, _ label: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            StatTile(value: value, label: label, compact: true)
        }
        .buttonStyle(.plain)
        .accessibilityLabel("\(label): \(value)")
    }

    private func load() async {
        do {
            async let numbers = BookingsAPI.counts(session: session)
            async let upcoming = BookingsAPI.list("upcoming", session: session)
            async let past = BookingsAPI.total("past", session: session)
            async let open = InvitationsAPI.list(eligibleOnly: true, query: "", session: session)
            counts = try await numbers
            next = try await upcoming.first
            completed = try await past
            if let invitations = try? await open {
                eligible = invitations.count
                fresh = invitations.filter(\.isNew)
                openList = Array(invitations.filter { !$0.isNew }.prefix(8))
            }
        } catch {
            session.handle(error)
        }
        activity = try? await ActivityAPI.list(session) // the bell's unread dot
        loaded = true
    }
}
