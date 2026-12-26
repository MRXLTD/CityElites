import DesignSystem
import SwiftUI

/// The brand's first tab (the web's Desk), a mosaic of tiles like the
/// creator's Home (user decision 2026-12-26): who comes next, Scan, the
/// requests by their faces (each opens its request, where it is answered) and
/// the figures that open their lists; below, how it is going, in words.
struct DeskScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    /// A tile was tapped: Requests on that list.
    var open: (BookingsScreen.Scope) -> Void

    @State private var desk: Desk?
    @State private var members: [ClubPage.Member] = []
    @State private var failure: String?
    @State private var path: [AppRoute] = []

    var body: some View {
        NavigationStack(path: $path) {
            HeaderPage(session.shown?.displayName ?? "Desk") {
                EmptyView()
            } content: {
                VStack(alignment: .leading, spacing: 28) {
                    if let failure { FormMessage(failure) }
                    if let desk {
                        content(desk)
                    } else if failure == nil {
                        TilePlaceholder()
                    }
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 32)
            }
            .refreshable { await load() }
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
                    number(d.counts.toApprove, "To approve", .past)
                    NumberTile(d.rating ?? "New", "Rating")
                }
            }
        }

        if !members.isEmpty { part { club } }
        part { going(d) }
        if !d.insights.topInvitations.isEmpty { part { topInvitations(d) } }
    }

    @ViewBuilder
    private func hero(_ d: Desk) -> some View {
        if let next = d.next {
            NavigationLink(value: AppRoute.booking(next.code)) {
                PhotoTile(image: d.nextPhotoUrl.url ?? next.creator.imageUrl.url, person: next.creatorName, tag: d.nextIsToday ? "Arriving today" : "Next arrival",
                          title: next.creatorName, detail: "\(next.offer.title) · \(next.when)", hero: true)
            }
            .buttonStyle(.plain)
        } else if let top = d.insights.topInvitations.first {
            NavigationLink(value: AppRoute.houseInvitation(top.code)) {
                PhotoTile(image: top.coverUrl.url, tag: "Top invitation", title: top.title, detail: "Nobody is booked for today.", hero: true)
            }
            .buttonStyle(.plain)
        } else {
            Card {
                Text("Nobody is booked for today.").font(.subheadline).foregroundStyle(theme.fgMuted).frame(maxWidth: .infinity, alignment: .leading)
            }
        }
    }

    private func scanRow(_ d: Desk) -> some View {
        HStack(alignment: .top, spacing: TileHeight.gap) {
            NavigationLink(value: AppRoute.scan) { ActionTile("Scan", systemImage: "qrcode.viewfinder") }
                .buttonStyle(.plain)
                .accessibilityLabel("Scan a card")
            VStack(spacing: TileHeight.gap) {
                number(d.counts.today, "Arriving today", .upcoming)
                number(d.counts.upcoming, "Upcoming", .upcoming)
            }
        }
    }

    private func number(_ value: Int, _ label: String, _ scope: BookingsScreen.Scope) -> some View {
        Button { open(scope) } label: { NumberTile("\(value)", label) }.buttonStyle(.plain)
    }

    /// Who is waiting for an answer, by their faces.
    private func requests(_ d: Desk) -> some View {
        Card {
            VStack(alignment: .leading, spacing: 14) {
                HStack(alignment: .firstTextBaseline) {
                    // Quieter when there is nothing to do (user decision 2026-12-26).
                    Text(waiting(d.counts.requests)).displayFont(d.counts.requests == 0 ? 16 : 20, relativeTo: d.counts.requests == 0 ? .body : .title3).foregroundStyle(theme.fg)
                    Spacer(minLength: 8)
                    Button("See all") { open(.requests) }.font(.subheadline).foregroundStyle(theme.accent)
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
        count == 0 ? "Nothing is waiting for you." : HouseText.count(count, "request waiting", "requests waiting")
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

    private var club: some View {
        VStack(alignment: .leading, spacing: 12) {
            HStack(alignment: .firstTextBaseline) {
                // The Club's own mark, as in the menu (user decision 2026-12-26).
                HStack(spacing: 8) {
                    LogoMark(crown: theme.accent, bar: theme.accent).frame(height: 16)
                    SectionTitle("The Club")
                }
                Spacer()
                NavigationLink(value: AppRoute.club) { Text("See all") }.font(.subheadline).foregroundStyle(theme.accent)
            }
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(alignment: .top, spacing: 16) {
                    ForEach(members) { m in
                        NavigationLink(value: AppRoute.profile(m.username)) {
                            VStack(spacing: 6) {
                                Avatar(name: m.name, imageURL: m.imageUrl.url, size: 76, elite: m.isElite)
                                Text(m.name).font(.footnote.weight(.medium)).foregroundStyle(theme.fg).lineLimit(1)
                                Text(StandingText.short(m.audience)).font(.caption).foregroundStyle(theme.fgMuted)
                            }
                            .frame(width: 88)
                        }
                        .buttonStyle(.plain)
                        .accessibilityElement(children: .combine)
                    }
                }
            }
            .scrollClipDisabled()
        }
    }

    private func going(_ d: Desk) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle("How it’s going")
            Text(HouseText.count(d.insights.requestsThisWeek, "new request", "new requests") + " this week")
                .font(.subheadline).foregroundStyle(theme.fgMuted)
            VStack(spacing: 0) {
                FactRow("Audience", StandingText.audience(d.insights.totalReach))
                Divider().overlay(theme.border)
                FactRow("Requests", HouseText.welcome(d.insights.approvalRate))
                Divider().overlay(theme.border)
                FactRow("Replies", StandingText.replies(d.insights.responseMinutes.map { Int($0) }))
                Divider().overlay(theme.border)
                FactRow("Collaborations", StandingText.collaborations(d.insights.completed))
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        }
    }

    private func topInvitations(_ d: Desk) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle("Top invitations")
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
                Text(HouseText.count(top.requests, "request", "requests")).font(.subheadline).foregroundStyle(theme.fgMuted)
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
            desk = try await HouseAPI.desk(session)
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
        if let page = try? await HouseAPI.club(ClubFilters(sort: .newest), page: 1, session) { members = Array(page.data.prefix(12)) }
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
                Text("We’re looking at your brand").displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
                Text("Have a look around while you wait. You can publish and invite as soon as it’s approved. We’ll email you.")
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
            if isTop { LogoMark(crown: theme.accent, bar: theme.accent).frame(height: 10) }
            Text(label)
        }
        .font(.caption)
        .foregroundStyle(isTop ? theme.accent : theme.fgMuted)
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
