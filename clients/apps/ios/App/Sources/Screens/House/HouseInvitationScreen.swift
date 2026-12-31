import DesignSystem
import SwiftUI

/// One of the brand's invitations as it sees it itself (user decision 2026-12-30, picture 3B;
/// the web's `HouseInvitationScreen`): what has come of it first; what it says is behind Edit.
struct HouseInvitationScreen: View {
    /// Who is coming, on this page: the rest is under Bookings.
    private static let most = 5

    @Environment(\.theme) private var theme
    @Environment(\.openRoute) private var openRoute
    @Environment(\.openList) private var openList
    @Environment(Session.self) private var session
    let code: String

    @State private var invitation: HouseInvitation?
    @State private var coming: [Booking] = []
    /// The plan that has the results.
    @State private var upgrade: HouseOptions.Upgrade?
    @State private var failure: String?
    @State private var working = false
    @State private var inviting = false
    /// Publish it again: the builder with everything but the dates filled in (user decision 2026-12-25).
    @State private var repeating = false

    var body: some View {
        page
            .background(theme.bg)
            .toolbar {
                if invitation != nil {
                    ToolbarItem(placement: .topBarTrailing) { Button(tr("Edit")) { openRoute(.editInvitation(code)) } }
                    ToolbarItem(placement: .topBarTrailing) { more }
                }
            }
            // Back from Edit too.
            .onAppear { Task { await load() } }
            .refreshable { await load() }
            .afterPayment { await load() }
            .sheet(isPresented: $inviting) { InviteCreators(code: code) }
            .fullScreenCover(isPresented: $repeating) {
                BuilderScreen(repeating: invitation) { published in
                    repeating = false
                    openRoute(.houseInvitation(published.code))
                }
            }
    }

    private var more: some View {
        Menu {
            Button(tr("Edit"), systemImage: "pencil") { openRoute(.editInvitation(code)) }
            Button(tr("Publish it again with new dates"), systemImage: "doc.on.doc") { repeating = true }
        } label: {
            Image(systemName: "ellipsis")
        }
        .accessibilityLabel(tr("More"))
    }

    @ViewBuilder
    private var page: some View {
        if invitation == nil, let failure {
            PageScrollView { FormMessage(failure).padding(20) }.topGlass()
        } else {
            PhotoPage(photos: invitation?.imageURLs ?? [], isReady: invitation != nil, title: invitation?.title ?? "", tag: invitation.map { AnyView(tag($0)) }, eyebrow: InvitationText.type(invitation?.collaborationType) ?? "", facts: invitation.map(facts) ?? []) {
                if let invitation { content(invitation) }
            }
        }
    }

    private func facts(_ i: HouseInvitation) -> [PhotoCard.Fact] {
        [.init(i.rewards.map { InvitationText.reward($0.type) }.joined(separator: " + "), systemImage: "gift")]
    }

    private func tag(_ i: HouseInvitation) -> StatusPill {
        if !i.isOn { return StatusPill(tr("Paused"), tone: .warning) }
        return i.isLive == false ? StatusPill(tr("Ended"), tone: .neutral) : StatusPill(tr("Open"), tone: .positive)
    }

    @ViewBuilder
    private func content(_ i: HouseInvitation) -> some View {
        if let failure { FormMessage(failure) }
        FactTiles([Fact(tr("When"), systemImage: "calendar", value: i.dates ?? tr("No dates ahead"))])
        part {
            VStack(spacing: 12) {
                numbers(i)
                eligible(i)
            }
        }
        part { results(i) }
        SwitchCard(tr("Open for requests"), isOn: Binding(get: { i.isOn }, set: { on in Task { await set(on) } })).disabled(working)
        if i.isLive != false, i.isOn {
            Button { inviting = true } label: { Label(tr("Invite creators"), systemImage: "plus") }.buttonStyle(.secondary)
        }
        part { whoComes }
        Button { repeating = true } label: { QuietLabel(tr("Publish it again with new dates")) }.buttonStyle(.plain).frame(maxWidth: .infinity)
    }

    private func numbers(_ i: HouseInvitation) -> some View {
        LazyVGrid(columns: ProfileScreen.grid, spacing: 12) {
            Button { openList(.requests) } label: { NumberTile(HouseText.figure(i.counts.requests), tr("Requests", count: i.counts.requests), systemImage: "bubble.left.and.bubble.right") }
            Button { openList(.upcoming) } label: { NumberTile(HouseText.figure(i.counts.booked ?? i.counts.upcoming), tr("Booked", count: i.counts.booked ?? i.counts.upcoming), systemImage: "calendar") }
        }
        .buttonStyle(.plain)
    }

    private func eligible(_ i: HouseInvitation) -> some View {
        Button { openRoute(.editInvitation(code)) } label: { NumberTile(HouseText.figure(i.reach?.eligible ?? 0), tr("Eligible members", count: i.reach?.eligible ?? 0), systemImage: "person.2") }.buttonStyle(.plain)
    }

    /// What came of it, from being seen to the people it reached; part of the paid plans (user decision 2026-12-31).
    @ViewBuilder
    private func results(_ i: HouseInvitation) -> some View {
        if i.results != nil || upgrade != nil {
            VStack(alignment: .leading, spacing: 12) {
                SectionTitle(tr("Results"))
                if let r = i.results {
                    part { rows(r, i) }
                    if r.visits > 0, ["review", "advertisement"].contains(i.collaborationType ?? "") {
                        Button(tr("See the content")) { openRoute(.content(code)) }.buttonStyle(.secondary)
                    }
                } else if let upgrade {
                    UpgradeCard(upgrade: upgrade, shape: .row)
                }
            }
        }
    }

    private func rows(_ r: HouseInvitation.Results, _ i: HouseInvitation) -> some View {
        let came: String = i.collaborationType == "gift" ? tr("Gifts received") : i.remote == true ? tr("Collaborations") : tr("Visits")
        return VStack(spacing: 0) {
            FactRow(tr("Seen by"), HouseText.count(r.seen, tr("1 creator"), { tr("\($0) creators") }, none: tr("Nobody yet")))
            Divider().overlay(theme.border)
            FactRow(tr("Requests"), r.requests > 0 ? HouseText.figure(r.requests) : tr("None yet"))
            Divider().overlay(theme.border)
            FactRow(came, r.visits > 0 ? HouseText.figure(r.visits) : tr("None yet"))
            Divider().overlay(theme.border)
            FactRow(tr("Audience reached"), r.audience > 0 ? StandingText.audience(r.audience) : tr("None yet"))
        }
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }

    private var whoComes: some View {
        VStack(alignment: .leading, spacing: 12) {
            HStack(alignment: .firstTextBaseline) {
                SectionTitle(tr("Who’s coming"))
                Spacer(minLength: 8)
                if coming.count > Self.most { Button(tr("See all")) { openList(.upcoming) }.font(.subheadline).foregroundStyle(theme.fgMuted).frame(minHeight: 44) }
            }
            if coming.isEmpty {
                Text(tr("Nobody is booked yet.")).font(.subheadline).foregroundStyle(theme.fgMuted)
            } else {
                RaisedRows(items: Array(coming.prefix(Self.most)), inset: 72) { booking in
                    NavigationLink(value: AppRoute.booking(booking.code)) { row(booking) }.buttonStyle(.plain)
                }
            }
        }
    }

    private func row(_ b: Booking) -> some View {
        HStack(spacing: 12) {
            Avatar(name: b.creatorName, imageURL: b.creator.imageUrl.url, size: 44, elite: b.creator.isElite)
            VStack(alignment: .leading, spacing: 2) {
                Text(b.creatorName).displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg).lineLimit(1)
                Text(b.when).font(.footnote).foregroundStyle(theme.fgMuted)
            }
            Spacer(minLength: 8)
            StatusPill(BookingText.status(b.status), tone: BookingText.tone(b.status))
        }
        .padding(14)
        .contentShape(Rectangle())
    }

    private func set(_ on: Bool) async {
        await run { try await HouseAPI.update(code, InvitationPatch(status: on ? "active" : "inactive"), session) }
    }

    private func load() async {
        await run { try await HouseAPI.invitation(code, session) }
        if let invitation, invitation.results == nil { upgrade = (try? await HouseAPI.options(session))?.upgrade("results") }
        if let upcoming = try? await BookingsAPI.list("upcoming", session: session) { coming = upcoming.filter { $0.offer.code == code } }
    }

    private func run(_ call: () async throws -> HouseInvitation) async {
        working = true
        defer { working = false }
        do {
            invitation = try await call()
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Creators who fit, to tick and invite; everybody else is in The Club.
private struct InviteCreators: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(\.openRoute) private var openRoute
    @Environment(Session.self) private var session
    let code: String
    @State private var options: HouseOptions?
    @State private var people: [SuggestedCreator]?
    @State private var chosen: [String] = []
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    Text(tr("They get the first date with a place, and may propose another.")).font(.subheadline).foregroundStyle(theme.fgMuted)
                    part { list }
                    if let failure { FormMessage(failure) }
                    if people?.isEmpty == false {
                        Button { Task { await send() } } label: {
                            if working { ProgressView().tint(theme.actionFg) } else { Text(chosen.isEmpty ? tr("Invite") : tr("Invite \(chosen.count)")) }
                        }
                        .buttonStyle(.primary)
                        .disabled(chosen.isEmpty || working)
                    }
                    Button {
                        dismiss()
                        openRoute(.club)
                    } label: { QuietLabel(tr("Look in The Club")) }.buttonStyle(.plain).frame(maxWidth: .infinity)
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(tr("Invite creators"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
            .task { await load() }
        }
        .presentationDetents([.large])
    }

    @ViewBuilder
    private var list: some View {
        if let plan = options?.upgrade("invites") ?? options?.upgrade("suggestions") {
            UpgradeCard(upgrade: plan, shape: .row)
        } else if let people {
            if people.isEmpty {
                Text(tr("Nobody new fits right now.")).foregroundStyle(theme.fgMuted)
            } else {
                PeopleToInvite(people: people, chosen: $chosen)
            }
        } else if failure == nil {
            LoadingRows(5, lead: .round, title: 120)
        }
    }

    private func load() async {
        do {
            options = try await HouseAPI.options(session)
            people = try await HouseAPI.suggestions(code, session)
        } catch {
            session.handle(error)
            // The plan leaves them out: the card says so.
            if (error as? APIError)?.code != "plan_limit" { failure = error.localizedDescription }
        }
    }

    private func send() async {
        working = true
        failure = nil
        defer { working = false }
        do {
            for username in chosen {
                _ = try await HouseAPI.invite(username, to: code, session)
                people?.removeAll { $0.username == username }
                chosen.removeAll { $0 == username }
            }
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
