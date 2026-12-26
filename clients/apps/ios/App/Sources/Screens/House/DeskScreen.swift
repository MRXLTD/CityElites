import DesignSystem
import SwiftUI

/// The brand's first tab (the web's Desk), laid out like the creator's Home:
/// four figures that open their lists, today's arrivals, the requests to
/// answer, the Club and how it is going, in words.
struct DeskScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    /// A tile was tapped: Requests on that list.
    var open: (BookingsScreen.Scope) -> Void

    @State private var desk: Desk?
    @State private var members: [ClubPage.Member] = []
    @State private var failure: String?
    @State private var path: [AppRoute] = []
    /// The request being answered, and what went wrong with it.
    @State private var answering: String?
    @State private var refusal: (code: String, text: String)?

    private let columns = [GridItem(.flexible(), spacing: 10), GridItem(.flexible(), spacing: 10)]

    var body: some View {
        NavigationStack(path: $path) {
            // The brand's name and the scanner's button on one line (user decision 2026-12-24).
            HeaderPage(session.shown?.displayName ?? "Desk") {
                GlassIconButton("Scan a card", systemImage: "qrcode.viewfinder", accent: true) { path.append(.scan) }
            } content: {
                VStack(alignment: .leading, spacing: 28) {
                    if let failure { FormMessage(failure) }
                    if let desk {
                        content(desk)
                    } else if failure == nil {
                        ProgressView().frame(maxWidth: .infinity).padding(.top, 60)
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

        LazyVGrid(columns: columns, spacing: 10) {
            part { tile(d.counts.requests, "Requests", .requests) }
            part { tile(d.counts.today, "Arriving today", .upcoming) }
            part { tile(d.counts.upcoming, "Upcoming", .upcoming) }
            part { tile(d.counts.toApprove, "To approve", .past) }
        }

        VStack(alignment: .leading, spacing: 12) {
            SectionTitle("Arriving today")
            if d.arrivals.isEmpty {
                Text("Nobody is booked for today.").font(.subheadline).foregroundStyle(theme.fgMuted)
            } else {
                Card {
                    VStack(spacing: 14) {
                        ForEach(d.arrivals) { c in
                            NavigationLink(value: AppRoute.booking(c.code)) { PersonRow(booking: c) }.buttonStyle(.plain)
                        }
                        NavigationLink(value: AppRoute.scan) { Label("Scan a card", systemImage: "qrcode.viewfinder") }
                            .buttonStyle(.primary)
                    }
                }
            }
        }

        VStack(alignment: .leading, spacing: 12) {
            heading("Requests waiting") { open(.requests) }
            if d.requests.isEmpty {
                Text("Nothing is waiting for you.").font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            ForEach(d.requests) { request($0) }
        }

        if !members.isEmpty {
            VStack(alignment: .leading, spacing: 12) {
                HStack(alignment: .firstTextBaseline) {
                    SectionTitle("The Club")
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

        if !d.insights.topInvitations.isEmpty {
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

    private func heading(_ title: String, seeAll: @escaping () -> Void) -> some View {
        HStack(alignment: .firstTextBaseline) {
            SectionTitle(title)
            Spacer()
            Button("See all", action: seeAll).font(.subheadline).foregroundStyle(theme.accent)
        }
    }

    private func tile(_ value: Int, _ label: String, _ scope: BookingsScreen.Scope) -> some View {
        Button { open(scope) } label: { StatTile(value: "\(value)", label: label, compact: true) }
            .buttonStyle(.plain)
            .accessibilityLabel("\(label): \(value)")
    }

    /// Accept or decline without leaving the Desk; the row opens the whole request.
    private func request(_ c: Booking) -> some View {
        Card {
            VStack(alignment: .leading, spacing: 14) {
                NavigationLink(value: AppRoute.booking(c.code)) { PersonRow(booking: c, showsAudience: true) }.buttonStyle(.plain)
                if let note = c.introNote, !note.isEmpty {
                    Text("“\(note)”").font(.subheadline).foregroundStyle(theme.fgMuted).lineLimit(3)
                }
                HStack(spacing: 10) {
                    if c.can("accept") {
                        Button("Accept") { Task { await answer("accept", c) } }.buttonStyle(.primary)
                    }
                    if c.can("decline") {
                        Button("Decline") { Task { await answer("decline", c) } }.buttonStyle(.secondary)
                    }
                    // One the brand sent itself: it waits for the creator.
                    if c.can("cancel") {
                        Button("Withdraw") { Task { await answer("cancel", c) } }.buttonStyle(.secondary)
                    }
                }
                .disabled(answering != nil)
                if let refusal, refusal.code == c.code { FormMessage(refusal.text) }
            }
        }
    }

    private func answer(_ action: String, _ c: Booking) async {
        answering = c.code
        refusal = nil
        defer { answering = nil }
        do {
            _ = try await BookingsAPI.act(action, on: c.code, session: session)
            await load()
        } catch {
            session.handle(error)
            refusal = (c.code, error.localizedDescription)
        }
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

/// A creator in a brand's list: photo, name, then the invitation and the date
/// (or, before deciding, their audience and platforms).
struct PersonRow: View {
    @Environment(\.theme) private var theme
    let booking: Booking
    var showsAudience = false

    var body: some View {
        HStack(spacing: 12) {
            Avatar(name: booking.creatorName, imageURL: booking.creator.imageUrl.url, size: 56, elite: booking.creator.isElite)
            VStack(alignment: .leading, spacing: 3) {
                HStack(spacing: 6) {
                    Text(booking.creatorName).font(.headline).foregroundStyle(theme.fg).lineLimit(1)
                    StatusTag(badge: booking.creator.badge)
                }
                if showsAudience {
                    Text(StandingText.audience(booking.creator.followers)).font(.subheadline).foregroundStyle(theme.accent)
                }
                Text(booking.offer.title).font(.subheadline).foregroundStyle(theme.fg).lineLimit(1)
                Text(booking.when).font(.subheadline).foregroundStyle(theme.fgMuted).lineLimit(1)
            }
            Spacer(minLength: 8)
            Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
        }
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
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
