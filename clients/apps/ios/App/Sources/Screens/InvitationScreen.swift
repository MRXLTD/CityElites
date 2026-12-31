import DesignSystem
import SwiftUI

/// One invitation (the web's drawer over Discover): its photos fill the top with the title and the
/// tag on them, then the brand, the same four answers as on a booking, and the request: a date,
/// party size, the place when there are several, and a note (user decision 2026-12-30, picture 2A).
struct InvitationScreen: View {
    @Environment(\.theme) private var theme
    @Environment(\.openRoute) private var openRoute
    @Environment(Session.self) private var session
    let code: String

    @State private var invitation: Invitation?
    @State private var failure: String?
    @State private var slotId: Int?
    @State private var party = 1
    @State private var locationId: Int?
    @State private var note = ""
    @State private var sending = false
    @State private var sendError: String?

    var body: some View {
        page
            .background(theme.bg)
            .safeAreaInset(edge: .bottom) {
                if let invitation, asks(invitation) { part { requestBar(invitation) } }
            }
            .task { await load() }
    }

    @ViewBuilder
    private var page: some View {
        if invitation == nil, let failure {
            PageScrollView { FormMessage(failure).padding(20) }.topGlass()
        } else {
            PhotoPage(photos: invitation?.imageURLs ?? [], muted: invitation?.isIneligible == true, isReady: invitation != nil, title: invitation?.title ?? "", tag: invitation?.photoTag.map { AnyView($0) }, eyebrow: whose, facts: invitation.map(facts) ?? []) {
                if let invitation { content(invitation) }
            }
        }
    }

    private var whose: String {
        [invitation?.brand.name, InvitationText.type(invitation?.collaborationType)].compactMap { $0 }.joined(separator: " · ")
    }

    /// The same as on its card, and where.
    private func facts(_ inv: Invitation) -> [PhotoCard.Fact] {
        var out: [PhotoCard.Fact] = []
        // The dates are off the photo (user decision 2026-12-30): their tile stands right below.
        if inv.remote == true {
            out.append(.init(tr("Remote"), systemImage: "point.topleft.down.to.point.bottomright.curvepath"))
        } else if inv.locations.count == 1, inv.gift == nil || inv.gift?.by == "pickup" {
            out.append(.init(inv.locations[0].label ?? inv.locations[0].address, systemImage: "mappin.and.ellipse"))
        }
        if let places = inv.placesLine { out.append(.init(places, systemImage: "person.2")) }
        out.append(.init(inv.rewardsLine, systemImage: "gift"))
        return out
    }

    /// The order of the web's phone page.
    @ViewBuilder
    private func content(_ inv: Invitation) -> some View {
        part { brand(inv) }
        part { eligibility(inv) }
        if let mine = inv.myCollaboration, !inv.canAsk { part { standing(inv, mine) } }
        // Above the tiles (user decision 2026-12-31).
        if inv.ask == "repeat" { Notice(tr("You have been here before. You can ask for another date."), tone: .warning) }
        part { tiles(inv) }
        if let description = inv.description, !description.isEmpty {
            Text(description).foregroundStyle(theme.fgMuted).frame(maxWidth: .infinity, alignment: .leading)
        }
        if asks(inv), inv.gift == nil { part { dates(inv) } }
        part { about(inv) }
        if asks(inv) { part { form(inv) } }
        FoldRows(rows(inv))
        if leadsNowhere(inv) { Similar(code: inv.code) }
        ReportLink(title: tr("Report this invitation"), name: inv.brand.name, subject: .invitation(code: inv.code))
            .frame(maxWidth: .infinity)
    }

    // MARK: - What it is

    /// Whether there is anything to send from here.
    private func asks(_ inv: Invitation) -> Bool { inv.canAsk && !inv.isClosed }
    /// Open to this member by now, and not kept for others.
    private func mayAsk(_ inv: Invitation) -> Bool { inv.opensAt == nil && (inv.eligibility?.mayRequest ?? true) }
    /// By post or as a code it needs no place.
    private func hasPlace(_ inv: Invitation) -> Bool { inv.remote != true && (inv.gift == nil || inv.gift?.by == "pickup") }

    /// Full, declined, expired or by the brand's invitation alone: others may fit (user decisions 2026-12-25 and 30).
    private func leadsNowhere(_ inv: Invitation) -> Bool {
        inv.isFull || inv.isClosed || ["declined", "expired"].contains(inv.myCollaboration?.status ?? "")
    }

    private func brand(_ inv: Invitation) -> some View {
        HStack(spacing: 4) {
            PersonLine(name: inv.brand.name, image: inv.brand.imageUrl.url, rating: inv.brand.rating, username: inv.brand.username)
            if session.me?.isCreator != false {
                SaveButton(username: inv.brand.username, name: inv.brand.name, saved: SavedBrands.shared.has(inv.brand.username), brand: true)
            }
        }
    }

    /// What it is at the left with its own icon, how it stands above the way to it (user decision 2026-12-30).
    private func standing(_ inv: Invitation, _ mine: Invitation.Mine) -> some View {
        Card {
            HStack(spacing: 12) {
                Image(systemName: InvitationText.typeIcon(inv.collaborationType))
                    .foregroundStyle(theme.accent)
                    .frame(width: 44, height: 44)
                    .background(theme.surfaceRaised, in: Circle())
                    .accessibilityHidden(true)
                Text(mine.byBrand == true ? tr("Your invitation") : tr("Your request")).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg)
                Spacer(minLength: 0)
                VStack(alignment: .trailing, spacing: 8) {
                    StatusPill(BookingText.status(mine.status), tone: BookingText.tone(mine.status))
                    NavigationLink(value: AppRoute.booking(mine.code)) { Text(tr("View booking")) }.buttonStyle(.secondaryCompact)
                }
                // Its words are never cut off: the title takes a second line instead.
                .fixedSize()
            }
        }
    }

    private func tiles(_ inv: Invitation) -> some View {
        var facts: [Fact] = []
        if let gift = inv.gift {
            facts.append(Fact(tr("Handover"), systemImage: "gift", value: gift.label, detail: tr("Until \(BookingText.day(gift.until, anyTime: true))")))
        } else {
            facts.append(Fact(tr("When"), systemImage: "calendar", value: inv.when.value, detail: inv.when.detail))
        }
        if inv.remote == true {
            facts.append(AgreedFacts.remote)
        } else if hasPlace(inv), let place = inv.locations.first {
            if inv.locations.count > 1 {
                var cities: [String] = []
                for city in inv.locations.compactMap(\.city) where !cities.contains(city) { cities.append(city) }
                facts.append(Fact(tr("Where"), systemImage: "mappin.and.ellipse", value: tr("\(inv.locations.count) locations"), detail: cities.joined(separator: ", ")))
            } else {
                facts.append(AgreedFacts.place(place.name, lat: place.lat, lng: place.lng, address: place.address))
            }
        }
        facts.append(AgreedFacts.receive(inv.rewards, brand: false))
        facts.append(AgreedFacts.create(type: inv.collaborationType, summary: inv.contentSummary, days: inv.deliverDays, brand: false))
        return FactTiles(facts)
    }

    @ViewBuilder
    private func about(_ inv: Invitation) -> some View {
        VStack(alignment: .leading, spacing: 20) {
            TextBlock.brief(inv.brief, inv.languages)
            if !AgreedFacts.fits(inv.rewards) { RewardsSection(rewards: inv.rewards, brand: inv.brand.name) }
        }
    }

    private func rows(_ inv: Invitation) -> [FoldRows.Row] {
        var rows: [FoldRows.Row] = []
        if inv.guestsAllowed > 0, inv.gift == nil { rows.append(.init(tr("Guests"), value: inv.guestsAllowed == 1 ? tr("You plus 1") : tr("You plus up to \(inv.guestsAllowed)"))) }
        // What the brand asks for is not held against whoever lacks it (user decision 2026-12-30).
        if inv.eligibility?.eligible ?? true, let status = inv.minStatus { rows.append(.init(tr("Open to"), value: status.label)) }
        return rows
    }

    /// Being eligible is the usual thing and says nothing; quiet grey for whoever does not
    /// fit, and never why (user decisions 2026-12-30).
    @ViewBuilder
    private func eligibility(_ inv: Invitation) -> some View {
        if let mine = inv.myCollaboration, mine.byBrand == true, !["declined", "expired"].contains(mine.status) {
            // Whoever the brand invited need not fit what it asks for.
            Notice(tr("\(inv.brand.name) invited you."), tone: .notice)
        } else if let e = inv.eligibility {
            if !e.eligible {
                Notice(e.mayRequest
                    ? tr("The brand is choosing guests personally for this one. You’re welcome to send a request.")
                    : tr("This one is by personal invitation from the brand. There’s more waiting for you in Discover."), tone: .neutral)
            } else if let opens = inv.opensAt {
                Notice(tr("Opens to you on \(BookingText.moment(opens))."), tone: .notice)
            } else if let member = inv.earlyAs {
                Notice(tr("As \(member), you have special early access to this invitation."), tone: .notice)
            }
        }
    }

    // MARK: - The request

    private func dates(_ inv: Invitation) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(tr("Choose a date"))
            if inv.slots.isEmpty {
                Text(tr("No dates are open right now.")).font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(alignment: .top, spacing: 8) {
                    ForEach(inv.slots) { slot in date(slot) }
                }
            }
            .contentMargins(.horizontal, 20, for: .scrollContent)
            .padding(.horizontal, -20)
            if let hint = slotHint(inv) { Text(hint).font(.footnote).foregroundStyle(theme.fgMuted) }
        }
    }

    private func date(_ slot: Invitation.Slot) -> some View {
        let on: Bool = slotId == slot.id
        let places: String = slot.remaining > 0 ? tr("\(slot.remaining) left") : tr("Full")
        return Button {
            slotId = slot.id
            party = 1
        } label: {
            VStack(alignment: .leading, spacing: 2) {
                Text(slot.day).displayFont(16, relativeTo: .subheadline)
                Text(slot.time).font(.caption).opacity(0.8)
                Text(slot.instantBook ? tr("\(places) · Instant") : places).font(.caption).opacity(0.8)
            }
            .padding(.horizontal, 14)
            .padding(.vertical, 10)
            .choiceGlass(TokenShape(theme.radius.md), on: on)
        }
        .buttonStyle(.plain)
        .opacity(slot.remaining == 0 && !on ? 0.6 : 1)
        .accessibilityAddTraits(on ? .isSelected : [])
    }

    private func form(_ inv: Invitation) -> some View {
        VStack(alignment: .leading, spacing: 20) {
            let most: Int = inv.gift != nil ? 1 : chosen(inv)?.partySizeMax ?? inv.guestsAllowed + 1
            if most > 1 {
                // Additional guests, 0 to the number allowed; the party is you plus them.
                HStack {
                    Text(tr("Additional guests")).foregroundStyle(theme.fg)
                    Spacer()
                    Stepper("\(party - 1)", value: $party, in: 1 ... most).fixedSize().foregroundStyle(theme.fg)
                }
            }
            if needsPlace(inv) { places(inv) }
            FilledField(tr("A note to the brand"), multiline: true) {
                TextField(tr("Say hello, and why you would be a good fit."), text: $note, axis: .vertical)
                    .lineLimit(3 ... 8)
                    .padding(.vertical, 12)
                    .onChange(of: note) { if note.count > 500 { note = String(note.prefix(500)) } }
            }
            if let sendError { FormMessage(sendError) }
        }
    }

    private func places(_ inv: Invitation) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            SectionTitle(tr("Location"))
            FlowLayout(spacing: 8) {
                ForEach(inv.locations) { place in
                    let on: Bool = locationId == place.id
                    Button { locationId = place.id } label: {
                        Text(place.name)
                            .controlLabel(size: 11)
                            .padding(.horizontal, 14)
                            .frame(height: 40)
                            .choiceGlass(TokenShape(theme.radius.control), on: on)
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(on ? .isSelected : [])
                }
            }
        }
    }

    private func requestBar(_ inv: Invitation) -> some View {
        Button {
            Task { await request(inv) }
        } label: {
            if sending { ProgressView().tint(theme.actionFg) } else { Text(words(inv)) }
        }
        .buttonStyle(.primary)
        .disabled(!canRequest(inv) || sending)
        .padding(.horizontal, 20)
        .padding(.vertical, 12)
        .background(.bar)
    }

    /// Without the day, which is marked above it (user decision 2026-12-31).
    private func words(_ inv: Invitation) -> String {
        if waits(inv) { return tr("Join the waitlist") }
        if inv.gift != nil { return booksAtOnce(inv) ? tr("Accept this gift") : tr("Request this gift") }
        return booksAtOnce(inv) ? tr("Book now") : tr("Request")
    }

    private func canRequest(_ inv: Invitation) -> Bool {
        chosen(inv) != nil && (!needsPlace(inv) || locationId != nil) && mayAsk(inv)
    }

    private func chosen(_ inv: Invitation) -> Invitation.Slot? { inv.slots.first { $0.id == slotId } }
    /// A full date has a waitlist.
    private func waits(_ inv: Invitation) -> Bool { chosen(inv).map { $0.remaining <= 0 } ?? false }
    /// Some are booked without waiting for an answer.
    private func booksAtOnce(_ inv: Invitation) -> Bool { !waits(inv) && (inv.gift?.firstCome ?? (chosen(inv)?.instantBook == true)) }
    /// Several places to choose from; of a brand without one the server takes the nearest city.
    private func needsPlace(_ inv: Invitation) -> Bool { hasPlace(inv) && inv.locations.count > 1 }

    private func slotHint(_ inv: Invitation) -> String? {
        if waits(inv) { return tr("This date is full. We tell you as soon as a place opens up.") }
        return booksAtOnce(inv) ? tr("Booked at once, without waiting for an answer.") : nil
    }

    // MARK: - Loading and sending

    private func load() async {
        do {
            let found = try await InvitationsAPI.show(code, session: session)
            invitation = found
            failure = nil
            // A single open date is chosen for you (user decision 2026-12-19).
            if slotId == nil, found.slots.count == 1 { slotId = found.slots[0].id }
            if session.me?.isCreator == true { await SavedBrands.shared.load(session) }
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func request(_ inv: Invitation) async {
        guard let slotId else { return }
        sending = true
        sendError = nil
        defer { sending = false }
        do {
            let body = RequestBody(slotId: slotId, partySize: party, note: note.isEmpty ? nil : note, locationId: locationId)
            let booking = try await InvitationsAPI.request(inv.code, body: body, session: session)
            note = ""
            // The conversation begins with it (user decision 2026-12-31).
            openRoute(.thread(booking.code))
            await load()
        } catch {
            session.handle(error)
            sendError = error.localizedDescription
        }
    }
}

/// "What you receive": one card per reward, in the brand's words (the
/// invitation and the booking pages).
struct RewardsSection: View {
    @Environment(\.theme) private var theme
    let rewards: [Invitation.Reward]
    let brand: String
    var title = tr("What you receive")

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(title)
            ForEach(rewards, id: \.self) { reward in
                Card {
                    VStack(alignment: .leading, spacing: 6) {
                        Text(InvitationText.reward(reward.type))
                            .displayFont(17, relativeTo: .headline)
                            .foregroundStyle(theme.fg)
                        Text(reward.details).font(.subheadline).foregroundStyle(theme.fgMuted)
                        if reward.type == "custom" {
                            Text(tr("Agreed directly between you and \(brand). {app} is not part of any payment."))
                                .font(.footnote).foregroundStyle(theme.fgSubtle)
                        }
                        if reward.type == "gift_card" {
                            Text(tr("Issued and honoured by \(brand)."))
                                .font(.footnote).foregroundStyle(theme.fgSubtle)
                        }
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                }
            }
        }
    }
}
