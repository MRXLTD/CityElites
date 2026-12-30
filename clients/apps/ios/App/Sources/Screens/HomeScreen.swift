import DesignSystem
import SwiftUI

/// The creator's Home, a mosaic of tiles like the web's (user decision
/// 2026-12-26): the next booking large (with Show card on the visit day), My
/// Card in its finish and light, the figures that open their lists, and below
/// them "Fresh, for you": the newest invitations as tall cards (user decisions
/// 2026-12-30).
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
    @State private var path: [AppRoute] = LaunchOptions.showsNotifications ? [.notifications] : []

    var body: some View {
        NavigationStack(path: $path) {
            HeaderPage(greeting) {
                HomeActions(path: $path)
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

    /// This week's first, without the one that is booked next.
    private var offered: [Invitation] {
        let all = (invitations ?? []).filter { $0.code != next?.offer.code }
        return all.filter(\.isNew) + all.filter { !$0.isNew }
    }

    /// With nothing booked an invitation takes the large tile.
    private var lead: Invitation? { loaded && next == nil ? offered.first : nil }
    private var others: [Invitation] { Array((lead == nil ? offered : Array(offered.dropFirst())).prefix(2)) }

    private var page: some View {
        VStack(alignment: .leading, spacing: 28) {
            PushCard()
            if session.me?.languagesMissing == true { languages }
            VStack(spacing: TileHeight.gap) {
                part { hero }
                part { cardRow }
                part { numberRow }
            }
            if !others.isEmpty { part { fresh } }
        }
        .padding(.horizontal, 20)
        .padding(.bottom, 32)
    }

    /// Until it is filled in: brands look for the languages of the content (user decision 2026-12-30).
    private var languages: some View {
        NavigationLink(value: AppRoute.account) {
            HStack(spacing: 14) {
                Image(systemName: "globe").font(.title3).foregroundStyle(theme.accent).accessibilityHidden(true)
                VStack(alignment: .leading, spacing: 2) {
                    Text("Which languages do you create in?").font(.headline).foregroundStyle(theme.fg)
                    Text("Add them to your profile, so the right invitations find you.").font(.subheadline).foregroundStyle(theme.fgMuted)
                }
                .multilineTextAlignment(.leading)
                Spacer(minLength: 0)
                Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
            }
            .padding(16)
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            .contentShape(TokenShape(theme.radius.lg))
        }
        .buttonStyle(.plain)
        .accessibilityElement(children: .combine)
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
                PhotoTile(image: lead.imageURLs.first, tag: lead.isNew ? "New" : "For you", title: lead.title, detail: [lead.brand.name, lead.nextDay].compactMap { $0 }.joined(separator: " · "), hero: true)
            }
            .buttonStyle(.plain)
        } else if loaded {
            Card {
                EmptyList(systemImage: "calendar", title: "Nothing booked yet", message: "Find an invitation and request a spot.", action: ("Browse invitations", { open(nil) }))
            }
        } else {
            TilePlaceholder()
        }
    }

    /// The account's own, so a new choice in Card settings shows here at once.
    private var finish: String { session.shown?.cardFinish ?? card?.finish ?? "" }
    private var shimmer: String { session.shown?.cardShimmer ?? card?.shimmer ?? "matte" }

    private var cardRow: some View {
        HStack(alignment: .top, spacing: TileHeight.gap) {
            Button { showsCard = true } label: {
                CardTile("My Card", status: card?.tierLabel ?? "", number: card?.numberInBlocks ?? "", finish: finish, shimmer: shimmer, seed: session.shown?.username ?? Sample.handle, elite: card?.isElite == true)
            }
            .buttonStyle(.plain)
            .accessibilityValue(Tokens.cardFinishes.first { $0.name == finish }?.label ?? "")
            VStack(spacing: TileHeight.gap) {
                number(invitations?.count, "Eligible now", accent: true) { open(nil) }
                number(counts?.requests, "Requests", "paperplane") { open(.requests) }
            }
        }
    }

    /// Below the other numbers, above the invitations (user decision 2026-12-26).
    private var numberRow: some View {
        HStack(spacing: TileHeight.gap) { upcoming; done }
    }

    private var upcoming: some View { number(counts?.upcoming, "Upcoming", "calendar") { open(.upcoming) } }
    private var done: some View { number(completed, "Completed", "checkmark") { open(.past) } }

    private func number(_ value: Int?, _ label: String, _ systemImage: String? = nil, accent: Bool = false, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            NumberTile(value.map(String.init) ?? "–", label, systemImage: systemImage, accent: accent)
        }
        .buttonStyle(.plain)
    }

    private var fresh: some View {
        VStack(alignment: .leading, spacing: 14) {
            HStack(alignment: .firstTextBaseline) {
                SectionTitle("Fresh, for you")
                Spacer()
                Button("See all") { open(nil) }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
            HStack(alignment: .top, spacing: TileHeight.gap) {
                ForEach(others) { InvitationLink(invitation: $0, shape: .tall) }
                // One alone stays as wide as one of two.
                if others.count == 1 { Color.clear.frame(maxWidth: .infinity, maxHeight: 1) }
            }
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
            async let saved: Void = SavedBrands.shared.load(session)
            // The large tile first.
            next = try await upcoming.first
            counts = try await numbers
            completed = try await past
            if let found = try? await open { invitations = found }
            await saved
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
