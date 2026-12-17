import DesignSystem
import SwiftUI

/// The creator's Home (the web's dashboard): figures, the next booking (with
/// Show card and Show PIN on the visit day) and, in a preview, sample invitations.
struct HomeScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool

    @State private var counts: BookingCounts?
    @State private var completed: Int?
    @State private var eligible: Int?
    @State private var next: Booking?
    @State private var loaded = false

    private let columns = [GridItem(.flexible(), spacing: 12), GridItem(.flexible(), spacing: 12)]

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 28) {
                    LazyVGrid(columns: columns, spacing: 12) {
                        StatTile(value: figure(counts?.upcoming), label: "Upcoming")
                        StatTile(value: figure(counts?.requests), label: "Requests")
                        StatTile(value: figure(completed), label: "Completed")
                        StatTile(value: figure(eligible), label: "Eligible now")
                    }

                    VStack(alignment: .leading, spacing: 12) {
                        SectionTitle("Next booking")
                        if let next {
                            nextBooking(next)
                        } else if loaded {
                            Card {
                                EmptyList(systemImage: "ticket", title: "Nothing booked yet", message: "Find an invitation you like and request a spot.")
                            }
                        } else {
                            ProgressView().frame(maxWidth: .infinity).padding(.vertical, 24)
                        }
                    }

                    // Until Discover is on the server too, only a preview shows invitations here.
                    if session.me == nil {
                        VStack(alignment: .leading, spacing: 12) {
                            SectionTitle("New for you this week")
                            ScrollView(.horizontal, showsIndicators: false) {
                                HStack(alignment: .top, spacing: 16) {
                                    ForEach(Sample.invitations) { item in
                                        PhotoCard(title: item.title, subtitle: item.brand, detail: item.rewards, tag: item.tag, seed: item.id)
                                            .frame(width: 256)
                                    }
                                }
                            }
                        }
                    }
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 32)
            }
            .background(theme.bg)
            .navigationTitle(greeting)
            .navigationDestination(for: String.self) { code in
                BookingScreen(code: code, showsCard: $showsCard)
            }
            .toolbar {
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
        return "Hello, \(name.split(separator: " ").first.map(String.init) ?? name)."
    }

    private func figure(_ value: Int?) -> String {
        value.map(String.init) ?? "–"
    }

    @ViewBuilder
    private func nextBooking(_ c: Booking) -> some View {
        Card {
            VStack(alignment: .leading, spacing: 14) {
                NavigationLink(value: c.code) {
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
                    Text("Card won’t scan? Give the PIN instead")
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
                    PinAction(code: c.code)
                }
            }
        }
    }

    private func load() async {
        do {
            async let numbers = BookingsAPI.counts(session: session)
            async let upcoming = BookingsAPI.list("upcoming", session: session)
            async let past = BookingsAPI.total("past", session: session)
            async let open = InvitationsAPI.eligibleCount(session: session)
            counts = try await numbers
            next = try await upcoming.first
            completed = try await past
            eligible = try? await open
        } catch {
            session.handle(error)
        }
        loaded = true
    }
}

/// Just enough of the invitations list for Home's "Eligible now" (Discover comes next).
@MainActor
enum InvitationsAPI {
    private struct Lite: Decodable, Sendable {
        struct Eligibility: Decodable, Sendable { let eligible: Bool }
        let eligibility: Eligibility?
    }

    static func eligibleCount(session: Session) async throws -> Int {
        guard let api = session.api, session.me != nil else { return Sample.invitations.count }
        let page: Page<Lite> = try await api.get("invitations")
        return page.data.filter { $0.eligibility?.eligible == true }.count
    }
}
