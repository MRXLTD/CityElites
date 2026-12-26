import DesignSystem
import SwiftUI

/// The creator's Home, a mosaic of tiles like the web's (user decision
/// 2026-12-26): the next booking large (with Show card on the visit day), My
/// Card in its finish, the figures that open their lists and two new
/// invitations; the other open ones in a row below.
struct HomeScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    /// A tile was tapped: a Bookings list, or nil for Discover.
    var open: (BookingsScreen.Scope?) -> Void = { _ in }

    @State private var counts: BookingCounts?
    @State private var completed: Int?
    @State private var next: Booking?
    /// What this member is eligible for; nil until it is there.
    @State private var invitations: [Invitation]?
    @State private var card: MemberCardData?
    @State private var loaded = false
    @State private var path: [AppRoute] = []

    var body: some View {
        NavigationStack(path: $path) {
            HeaderPage(greeting) {
                myself
            } content: {
                page
            }
            .refreshable { await load() }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard, path: $path)
            .onAppear { Task { await load() } }
        }
    }

    /// Their own photo beside the greeting: it opens their profile.
    @ViewBuilder
    private var myself: some View {
        let name: String = session.shown?.displayName ?? Sample.member
        Button {
            path.append(.profile(session.shown?.username ?? Sample.handle))
        } label: {
            Avatar(name: name, imageURL: session.shown?.imageUrl.url, size: 44, elite: session.shown?.elite == true)
                .contentShape(Circle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel("Your profile")
    }

    /// This week's first, without the one that is booked next.
    private var offered: [Invitation] {
        let all = (invitations ?? []).filter { $0.code != next?.offer.code }
        return all.filter(\.isNew) + all.filter { !$0.isNew }
    }

    /// With nothing booked an invitation takes the large tile.
    private var lead: Invitation? { loaded && next == nil ? offered.first : nil }
    private var others: [Invitation] { lead == nil ? offered : Array(offered.dropFirst()) }

    private var page: some View {
        VStack(alignment: .leading, spacing: 28) {
            PushCard()
            VStack(spacing: TileHeight.gap) {
                part { hero }
                part { cardRow }
                part { photoRow }
            }
            if others.count > 2 { part { more } }
        }
        .padding(.horizontal, 20)
        .padding(.bottom, 32)
    }

    @ViewBuilder
    private var hero: some View {
        if let next {
            NavigationLink(value: AppRoute.booking(next.code)) {
                PhotoTile(image: next.offer.imageURLs.first, tag: "Next booking", title: next.offer.title, detail: "\(next.brand.name) · \(next.when)", hero: true, hasButton: next.showsCard)
            }
            .buttonStyle(.plain)
            .overlay(alignment: .bottomLeading) {
                if next.showsCard {
                    Button("Show card") { showsCard = true }
                        .buttonStyle(.primaryCompact)
                        .padding(.horizontal, 16)
                        .padding(.bottom, 11)
                }
            }
        } else if let lead {
            NavigationLink(value: AppRoute.invitation(lead.code)) {
                PhotoTile(image: lead.imageURLs.first, tag: lead.isNew ? "New" : "For you", title: lead.title, detail: lead.brand.name, hero: true)
            }
            .buttonStyle(.plain)
        } else if loaded {
            Card {
                EmptyList(systemImage: "calendar", title: "Nothing booked yet", message: "Find an invitation and request a spot.", action: ("Browse invitations", { open(nil) }))
            }
        } else {
            ProgressView().frame(maxWidth: .infinity, minHeight: 236)
        }
    }

    /// The account's own, so a new choice in Card settings shows here at once.
    private var finish: String { session.shown?.cardFinish ?? card?.finish ?? "" }

    private var cardRow: some View {
        HStack(alignment: .top, spacing: TileHeight.gap) {
            Button { showsCard = true } label: {
                CardTile("My Card", status: card?.tierLabel ?? "", number: card?.numberInBlocks ?? "", finish: finish, elite: card?.isElite == true)
            }
            .buttonStyle(.plain)
            .accessibilityValue(Tokens.cardFinishes.first { $0.name == finish }?.label ?? "")
            VStack(spacing: TileHeight.gap) {
                number(invitations?.count, "Eligible now", accent: true) { open(nil) }
                number(counts?.requests, "Requests") { open(.requests) }
            }
        }
    }

    /// Up to two invitations, and the last two numbers in what is left.
    @ViewBuilder
    private var photoRow: some View {
        let shown = Array(others.prefix(2))
        if shown.count == 1, let one = shown.first {
            HStack(alignment: .top, spacing: TileHeight.gap) {
                photo(one)
                VStack(spacing: TileHeight.gap) { upcoming; done }
            }
        } else {
            if shown.count == 2 {
                HStack(alignment: .top, spacing: TileHeight.gap) {
                    ForEach(shown) { photo($0) }
                }
            }
            HStack(spacing: TileHeight.gap) { upcoming; done }
        }
    }

    private var upcoming: some View { number(counts?.upcoming, "Upcoming") { open(.upcoming) } }
    private var done: some View { number(completed, "Completed") { open(.past) } }

    private func photo(_ item: Invitation) -> some View {
        NavigationLink(value: AppRoute.invitation(item.code)) {
            PhotoTile(image: item.imageURLs.first, tag: item.isNew ? "New" : "For you", title: item.title, detail: item.brand.name)
        }
        .buttonStyle(.plain)
    }

    private func number(_ value: Int?, _ label: String, accent: Bool = false, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            NumberTile(value.map(String.init) ?? "–", label, accent: accent)
        }
        .buttonStyle(.plain)
    }

    private var more: some View {
        let rest = Array(others.dropFirst(2).prefix(8))
        return VStack(alignment: .leading, spacing: 12) {
            HStack(alignment: .firstTextBaseline) {
                SectionTitle("Open invitations")
                Spacer()
                Button("See all") { open(nil) }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
            ScrollView(.horizontal, showsIndicators: false) {
                // Grid-sized cards: two in view, a third peeking.
                HStack(alignment: .top, spacing: 12) {
                    ForEach(rest) { item in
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

    /// "Hello, Leo"
    private var greeting: String {
        let name = session.shown?.displayName ?? Sample.member
        return "Hello, \(name.split(separator: " ").first.map(String.init) ?? name)"
    }

    private func load() async {
        if card == nil { card = session.api?.last("me/card") }
        do {
            async let numbers = BookingsAPI.counts(session: session)
            async let upcoming = BookingsAPI.list("upcoming", session: session)
            async let past = BookingsAPI.total("past", session: session)
            async let open = InvitationsAPI.list(eligibleOnly: true, query: "", session: session)
            counts = try await numbers
            next = try await upcoming.first
            completed = try await past
            if let found = try? await open { invitations = found }
        } catch {
            session.handle(error)
        }
        loaded = true
        // A preview build (no server) shows the sample member.
        guard let api = session.api, session.me != nil else {
            card = Sample.card
            return
        }
        if let mine: MemberCardData = try? await api.get("me/card") { card = mine }
    }
}
