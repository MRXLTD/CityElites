import DesignSystem
import SwiftUI

/// The creator's Home, a mosaic of tiles like the web's (user decision
/// 2026-12-26): the next booking large (without a button: My
/// Card is right below it, 2026-12-30), My Card in its finish and light, the figures that open their lists, and below
/// them "Fresh, for you": the newest invitations as small cards (user decisions
/// 2026-12-30).
struct HomeScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    /// A tile was tapped: a Bookings list, or nil for Discover.
    var open: (BookingsScreen.Scope?) -> Void = { _ in }

    @State private var counts: BookingCounts?
    @State private var completed: Int?
    /// What is happening right now, then what comes next, to swipe (user decision 2026-12-30).
    @State private var coming: [Booking] = []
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
        let booked = Set(coming.map(\.offer.code))
        let all = (invitations ?? []).filter { !booked.contains($0.code) }
        return all.filter(\.isNew) + all.filter { !$0.isNew }
    }

    /// With nothing booked an invitation takes the large tile.
    private var lead: Invitation? { loaded && coming.isEmpty ? offered.first : nil }
    private var others: [Invitation] { Array((lead == nil ? offered : Array(offered.dropFirst())).prefix(2)) }

    private var page: some View {
        VStack(alignment: .leading, spacing: 28) {
            PushCard()
            if session.me?.languagesMissing == true { languages }
            if loaded || !coming.isEmpty || invitations != nil {
                VStack(spacing: TileHeight.gap) {
                    part { hero }
                    part { cardRow }
                    part { numberRow }
                }
            } else {
                LoadingTiles()
            }
            if !others.isEmpty { part { fresh } }
        }
        .padding(.horizontal, 20)
        .padding(.bottom, 32)
    }

    /// Until it is filled in: brands look for the languages of the content (user decision 2026-12-30).
    private var languages: some View {
        NavigationLink(value: AppRoute.accountAt("languages")) {
            HStack(spacing: 14) {
                Image(systemName: "globe").font(.title3).foregroundStyle(theme.accent).accessibilityHidden(true)
                VStack(alignment: .leading, spacing: 2) {
                    Text(tr("Which languages do you create in?")).font(.headline).foregroundStyle(theme.fg)
                    Text(tr("Add them to your profile, so the right invitations find you.")).font(.subheadline).foregroundStyle(theme.fgMuted)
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
        if coming.count > 1 {
            TileRow(tr("Your upcoming bookings"), items: coming) { booking($0, .swipe) }
        } else if let next = coming.first {
            booking(next)
        } else if let lead {
            NavigationLink(value: AppRoute.invitation(lead.code)) {
                PhotoCard(.large, eyebrow: lead.brand.name, title: lead.title, facts: lead.nextDay.map { [PhotoCard.Fact($0, systemImage: "calendar")] } ?? [], tag: lead.photoTag, seed: lead.id, image: lead.imageURLs.first)
            }
            .buttonStyle(.plain)
        } else if loaded {
            Card {
                EmptyList(systemImage: "calendar", title: tr("Nothing booked yet"), message: tr("Find an invitation and request a spot."), action: (tr("Browse invitations"), { open(nil) }))
            }
        } else {
            LoadingTiles.Large()
        }
    }

    /// What is on it says when, so the line below needs only the time.
    private func booking(_ b: Booking, _ shape: PhotoCard.Shape = .large) -> some View {
        let isFirst: Bool = b.id == coming.first?.id
        let isNow: Bool = b.stage == "happening"
        let day: String? = b.slot.map { BookingText.day($0.startsAt, anyTime: $0.anyTime) }
        let tag: String = isNow ? tr("Happening now") : isFirst ? tr("Next booking") : day ?? tr("Next booking")
        let when: String = isFirst && !isNow || b.slot == nil ? b.when : b.time
        return NavigationLink(value: AppRoute.booking(b.code)) {
            PhotoCard(shape, eyebrow: b.brand.name, title: b.offer.title, facts: [.init(when, systemImage: "calendar")], tag: PhotoTag(tag), seed: b.id, image: b.offer.imageURLs.first)
        }
        .buttonStyle(.plain)
    }

    /// The account's own, so a new choice in Card settings shows here at once.
    private var finish: String { session.shown?.cardFinish ?? card?.finish ?? "" }
    private var shimmer: String { session.shown?.cardShimmer ?? card?.shimmer ?? "matte" }

    private var cardRow: some View {
        HStack(alignment: .top, spacing: TileHeight.gap) {
            Button { showsCard = true } label: {
                CardTile(tr("My Card"), status: card?.tierLabel ?? "", number: card?.numberInBlocks ?? "", finish: finish, shimmer: shimmer, seed: session.shown?.username ?? Sample.handle, elite: card?.isElite == true)
            }
            .buttonStyle(.plain)
            .accessibilityValue(Tokens.cardFinishes.first { $0.name == finish }?.label ?? "")
            VStack(spacing: TileHeight.gap) {
                number(invitations?.count, tr("Eligible now", count: invitations?.count ?? 0), accent: true) { open(nil) }
                number(counts?.requests, tr("Requests", count: counts?.requests ?? 0), "paperplane") { open(.requests) }
            }
        }
    }

    /// Below the other numbers, above the invitations (user decision 2026-12-26).
    private var numberRow: some View {
        HStack(spacing: TileHeight.gap) { upcoming; done }
    }

    private var upcoming: some View { number(counts?.upcoming, tr("Upcoming", count: counts?.upcoming ?? 0), "calendar") { open(.upcoming) } }
    private var done: some View { number(completed, tr("Completed", count: completed ?? 0), "checkmark") { open(.past) } }

    private func number(_ value: Int?, _ label: String, _ systemImage: String? = nil, accent: Bool = false, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            NumberTile(value.map(String.init) ?? "–", label, systemImage: systemImage, accent: accent)
        }
        .buttonStyle(.plain)
    }

    private var fresh: some View {
        VStack(alignment: .leading, spacing: 14) {
            HStack(alignment: .firstTextBaseline) {
                SectionTitle(tr("Fresh, for you"))
                Spacer()
                Button(tr("See all")) { open(nil) }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
            HStack(alignment: .top, spacing: TileHeight.gap) {
                ForEach(others) { InvitationLink(invitation: $0, shape: .small) }
                // One alone stays as wide as one of two.
                if others.count == 1 { Color.clear.frame(maxWidth: .infinity, maxHeight: 1) }
            }
        }
    }

    /// "Hello, Leo"
    private var greeting: String {
        let name = session.shown?.displayName ?? Sample.member
        return tr("Hello, \(name.split(separator: " ").first.map(String.init) ?? name)")
    }

    private func load() async {
        if card == nil { card = session.api?.last("me/card") }
        do {
            async let numbers = BookingsAPI.counts(session: session)
            async let now = BookingsAPI.list("now", session: session)
            async let upcoming = BookingsAPI.list("upcoming", session: session)
            // Never the cancelled or declined ones (user decision 2026-12-31).
            async let past = BookingsAPI.total("past", status: "completed", session: session)
            async let open = InvitationsAPI.list(eligibleOnly: true, query: "", session: session)
            async let saved: Void = SavedBrands.shared.load(session)
            // The large tile first.
            let happening = try await now.filter { $0.stage == "happening" }
            coming = Array((happening + (try await upcoming)).prefix(5))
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
