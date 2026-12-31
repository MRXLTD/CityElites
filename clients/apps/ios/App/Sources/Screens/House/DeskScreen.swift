import DesignSystem
import SwiftUI

/// The brand's Home (the Desk until 2026-12-30), a mosaic of tiles like the
/// creator's (user decision 2026-12-26): who comes next, to swipe, Scan, the
/// requests by their faces (each opens its request, where it is answered) and
/// the figures that open their lists; below, how it is going, in words.
struct DeskScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    /// A tile was tapped: Requests on that list.
    var open: (BookingsScreen.Scope) -> Void

    @State private var desk: Desk?
    /// The plan that has the numbers.
    @State private var upgrade: HouseOptions.Upgrade?
    @State private var failure: String?
    @State private var path: [AppRoute] = []

    var body: some View {
        NavigationStack(path: $path) {
            HeaderPage(session.shown?.displayName ?? tr("Home")) {
                HomeActions(path: $path)
            } content: {
                VStack(alignment: .leading, spacing: 28) {
                    if let failure { FormMessage(failure) }
                    if let desk {
                        content(desk)
                    } else if failure == nil {
                        LoadingTiles(wide: 1)
                    }
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 32)
            }
            .refreshable { await load() }
            .afterPayment { await load() }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: .constant(false), path: $path)
            .onAppear { Task { await load() } }
        }
    }

    @ViewBuilder
    private func content(_ d: Desk) -> some View {
        if session.me?.brandWaiting == true { WaitingCard() }
        PushCard()

        VStack(spacing: TileHeight.gap) {
            part { hero(d) }
            part { scanRow(d) }
            part { requests(d) }
            part {
                HStack(spacing: TileHeight.gap) {
                    number(d.counts.toApprove, tr("To approve", count: d.counts.toApprove), "camera", .now)
                    NumberTile(d.rating ?? tr("New"), tr("Rating"), systemImage: "checkmark.seal", rated: d.rating != nil)
                }
            }
            part {
                NavigationLink(value: AppRoute.club) {
                    ClubTile(tr("The Club"), detail: tr("Find your next collaboration"), faces: (d.clubFaces ?? []).compactMap(URL.init(string:)))
                }
                .buttonStyle(.plain)
            }
        }

        part { going(d) }
        if !d.insights.topInvitations.isEmpty { part { topInvitations(d) } }
    }

    @ViewBuilder
    private func hero(_ d: Desk) -> some View {
        let coming = d.coming ?? []
        if coming.count > 1 {
            TileRow(tr("Next arrivals"), items: coming) { arrival($0, d, .swipe) }
        } else if let next = coming.first {
            arrival(next, d)
        } else if let top = d.insights.topInvitations.first {
            NavigationLink(value: AppRoute.houseInvitation(top.code)) {
                PhotoCard(.large, title: top.title, facts: [.init(tr("Nobody is booked for today"), systemImage: "calendar")], tag: PhotoTag(tr("Top invitation")), image: top.coverUrl.url)
            }
            .buttonStyle(.plain)
        } else {
            Card {
                Text(tr("Nobody is booked for today.")).font(.subheadline).foregroundStyle(theme.fgMuted).frame(maxWidth: .infinity, alignment: .leading)
            }
        }
    }

    /// What is on it says today or the day, so the line below needs only the time.
    private func arrival(_ c: Desk.Coming, _ d: Desk, _ shape: PhotoCard.Shape = .large) -> some View {
        let b: Booking = c.booking
        let tag: String = b.stage == "happening" ? tr("Happening now") : d.isToday(c) ? tr("Arriving today") : b.slot.map { BookingText.day($0.startsAt, anyTime: $0.anyTime) } ?? tr("Next arrival")
        let facts: [PhotoCard.Fact] = b.slot == nil ? [] : [.init(b.time, systemImage: "clock")]
        return NavigationLink(value: AppRoute.booking(b.code)) {
            PhotoCard(shape, eyebrow: b.offer.title, title: b.creatorName, facts: facts, tag: PhotoTag(tag), initialsOf: b.creatorName, seed: b.id, image: c.photoUrl.url)
        }
        .buttonStyle(.plain)
    }

    private func scanRow(_ d: Desk) -> some View {
        HStack(alignment: .top, spacing: TileHeight.gap) {
            NavigationLink(value: AppRoute.scan) { ActionTile(tr("Scan"), systemImage: "qrcode.viewfinder") }
                .buttonStyle(.plain)
                .accessibilityLabel(tr("Scan a card"))
            VStack(spacing: TileHeight.gap) {
                number(d.counts.today, tr("Arriving today", count: d.counts.today), "mappin.and.ellipse", .upcoming)
                number(d.counts.upcoming, tr("Upcoming", count: d.counts.upcoming), "calendar", .upcoming)
            }
        }
    }

    private func number(_ value: Int, _ label: String, _ systemImage: String, _ scope: BookingsScreen.Scope) -> some View {
        Button { open(scope) } label: { NumberTile("\(value)", label, systemImage: systemImage) }.buttonStyle(.plain)
    }

    /// Who is waiting for an answer, by their faces.
    private func requests(_ d: Desk) -> some View {
        Card {
            VStack(alignment: .leading, spacing: 14) {
                HStack(alignment: .firstTextBaseline) {
                    // Quieter when there is nothing to do (user decision 2026-12-26).
                    Text(waiting(d.counts.requests)).displayFont(d.counts.requests == 0 ? 16 : 20, relativeTo: d.counts.requests == 0 ? .body : .title3).foregroundStyle(theme.fg)
                    Spacer(minLength: 8)
                    Button(tr("See all")) { open(.requests) }.font(.subheadline).foregroundStyle(theme.accent)
                }
                if !d.requests.isEmpty {
                    HStack(alignment: .top, spacing: 12) {
                        ForEach(d.requests.prefix(4)) { face($0) }
                    }
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }

    private func waiting(_ count: Int) -> String {
        HouseText.count(count, tr("1 request waiting"), { tr("\($0) requests waiting") }, none: tr("Nothing is waiting for you."))
    }

    private func face(_ c: Booking) -> some View {
        NavigationLink(value: AppRoute.booking(c.code)) {
            VStack(spacing: 6) {
                Avatar(name: c.creatorName, imageURL: c.creator.imageUrl.url, size: 56, elite: c.creator.isElite)
                Text(c.creatorName.split(separator: " ").first.map(String.init) ?? c.creatorName)
                    .font(.footnote).foregroundStyle(theme.fg).lineLimit(1)
            }
            .frame(width: 64)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel("\(c.creatorName), \(c.offer.title)")
    }

    private func going(_ d: Desk) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(tr("How it’s going"))
            if d.numbers == false {
                if let upgrade { UpgradeCard(upgrade: upgrade, shape: .row) }
            } else {
                part { numbers(d) }
            }
            NavigationLink(value: AppRoute.content(nil)) { contentRow }.buttonStyle(.plain)
        }
    }

    /// Everything creators delivered; without it in the plan its page says which one has it.
    private var contentRow: some View {
        HStack(spacing: 14) {
            Image(systemName: "camera").font(.system(size: 18)).foregroundStyle(theme.accent).frame(width: 24).accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 3) {
                Text(tr("Your content")).font(.headline).foregroundStyle(theme.fg)
                Text(tr("Everything creators delivered")).font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            Spacer(minLength: 8)
            Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
        }
        .padding(14)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }

    private func numbers(_ d: Desk) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(HouseText.count(d.insights.requestsThisWeek, tr("1 new request this week"), { tr("\($0) new requests this week") }, none: tr("No new requests this week")))
                .font(.subheadline).foregroundStyle(theme.fgMuted)
            VStack(spacing: 0) {
                FactRow(tr("Audience"), StandingText.audience(d.insights.totalReach))
                Divider().overlay(theme.border)
                FactRow(tr("Requests"), HouseText.welcome(d.insights.approvalRate))
                Divider().overlay(theme.border)
                FactRow(tr("Replies"), StandingText.replies(d.insights.responseMinutes.map { Int($0) }))
                Divider().overlay(theme.border)
                FactRow(tr("Collaborations"), StandingText.collaborations(d.insights.completed))
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        }
    }

    private func topInvitations(_ d: Desk) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(tr("Top invitations"))
            VStack(spacing: 0) {
                ForEach(d.insights.topInvitations) { top in
                    if top.id != d.insights.topInvitations.first?.id { Divider().overlay(theme.border).padding(.leading, 116) }
                    NavigationLink(value: AppRoute.houseInvitation(top.code)) { topRow(top) }.buttonStyle(.plain)
                }
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        }
    }

    private func topRow(_ top: Desk.Insights.Top) -> some View {
        HStack(spacing: 14) {
            Group {
                if let url = top.coverUrl.url { RemotePhoto(url: url) } else { PhotoPlaceholder(seed: 0) }
            }
            .frame(width: 88, height: 50)
            .clipShape(TokenShape(theme.radius.md))
            VStack(alignment: .leading, spacing: 3) {
                Text(top.title).font(.headline).foregroundStyle(theme.fg).lineLimit(1)
                Text(HouseText.count(top.requests, tr("1 request"), { tr("\($0) requests") }, none: tr("No requests"))).font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            Spacer(minLength: 8)
            Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
        }
        .padding(14)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }

    private func load() async {
        do {
            let now = try await HouseAPI.desk(session)
            if now.numbers == false { upgrade = (try? await HouseAPI.options(session))?.upgrade("numbers") }
            desk = now
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
        // Approved in the meantime?
        if session.me?.brandWaiting == true { await session.reloadMe() }
    }
}

/// A new brand looks around until our team has approved it (user decision 2026-12-25).
private struct WaitingCard: View {
    @Environment(\.theme) private var theme

    var body: some View {
        Card {
            VStack(alignment: .leading, spacing: 8) {
                Text(tr("We’re looking at your brand")).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
                Text(tr("Have a look around while you wait. You can publish and invite as soon as it’s approved. We’ll email you."))
                    .font(.subheadline)
                    .foregroundStyle(theme.fgMuted)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }
}

/// A member's status beside their name: a word, and only City Elite with the
/// logo's crown, in the accent (user decision 2026-12-23).
struct StatusTag: View {
    @Environment(\.theme) private var theme
    let label: String
    let isTop: Bool

    init(_ label: String, isTop: Bool) {
        self.label = label
        self.isTop = isTop
    }

    init?(badge: MemberCardData.Badge?) {
        guard let badge else { return nil }
        self.init(badge.label, isTop: badge.isTop)
    }

    var body: some View {
        HStack(spacing: 4) {
            if isTop { LogoMark(crown: theme.brand, bar: theme.brand).frame(height: 10) }
            Text(label)
        }
        .font(.caption)
        .foregroundStyle(isTop ? theme.eliteInk : theme.fgMuted)
        .lineLimit(1)
        .fixedSize()
    }
}

/// A label and its value, in a list of facts.
struct FactRow: View {
    @Environment(\.theme) private var theme
    let label: String
    let value: String

    init(_ label: String, _ value: String) {
        self.label = label
        self.value = value
    }

    var body: some View {
        HStack(alignment: .firstTextBaseline, spacing: 16) {
            Text(label).font(.subheadline).foregroundStyle(theme.fgMuted)
            Spacer(minLength: 8)
            Text(value).displayFont(17, relativeTo: .body).multilineTextAlignment(.trailing).foregroundStyle(theme.fg)
        }
        .padding(16)
        .accessibilityElement(children: .combine)
    }
}
