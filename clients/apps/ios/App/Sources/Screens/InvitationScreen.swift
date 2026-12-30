import DesignSystem
import SwiftUI

/// One invitation (the web's drawer over Discover): photos, what you
/// receive, whether you are eligible, and the request form: a date, party
/// size, the place when there are several, and a note.
struct InvitationScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Environment(\.openURL) private var openURL
    let code: String

    @State private var invitation: Invitation?
    @State private var failure: String?
    @State private var slotId: Int?
    @State private var party = 1
    @State private var locationId: Int?
    @State private var note = ""
    @State private var sending = false
    @State private var sendError: String?
    @State private var booked: String?

    var body: some View {
        PageScrollView {
            if let invitation {
                content(invitation)
            } else if let failure {
                FormMessage(failure).padding(20)
            } else {
                LoadingDetail()
            }
        }
        .topGlass()
        .background(theme.bg)
        .navigationBarTitleDisplayMode(.inline)
        .safeAreaInset(edge: .bottom) {
            if let invitation, invitation.canAsk, booked == nil, !invitation.isClosed {
                part { requestBar(invitation) }
            }
        }
        .task { await load() }
    }

    @ViewBuilder
    private func content(_ inv: Invitation) -> some View {
        VStack(alignment: .leading, spacing: 22) {
            PhotoCarousel(images: inv.imageURLs, seed: inv.id, muted: inv.isIneligible)
                .aspectRatio(16 / 9, contentMode: .fit)
                .clipShape(TokenShape(theme.radius.lg))

            VStack(alignment: .leading, spacing: 8) {
                NavigationLink(value: AppRoute.profile(inv.brand.username)) {
                    HStack(spacing: 6) {
                        Text(inv.brand.name)
                        Image(systemName: "chevron.right")
                    }
                    .controlLabel(size: 11)
                    .foregroundStyle(theme.accent)
                }
                .buttonStyle(.plain)
                Text(inv.title)
                    .displayFont(28)
                    .foregroundStyle(theme.fg)
            }

            // Order (user decision 2026-12-19): eligibility, description,
            // reach and guests, what you receive. What the brand asks for, the
            // type and the address are there before the request (2026-12-25).
            part { eligibility(inv) }

            if let description = inv.description, !description.isEmpty {
                Text(description)
                    .foregroundStyle(theme.fgMuted)
            }

            if let brief = inv.brief, !brief.isEmpty {
                VStack(alignment: .leading, spacing: 8) {
                    Text("What the brand asks for").controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                    Text(brief).foregroundStyle(theme.fg)
                }
            }

            part { facts(inv) }
            part { rewards(inv) }
            if let extra = inv.extra { ExtraCard(extra: extra) }

            if inv.mayRepeat == true, booked == nil {
                Text("You have been here before. You can ask for another date.").font(.subheadline).foregroundStyle(theme.noticeInk)
            }
            if let mine = inv.myCollaboration, !inv.canAsk || booked != nil {
                Card {
                    HStack {
                        VStack(alignment: .leading, spacing: 8) {
                            Text(booked == nil ? "Your request" : sentWords(mine.status)).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                            StatusPill(BookingText.status(mine.status), tone: BookingText.tone(mine.status))
                        }
                        Spacer(minLength: 12)
                        NavigationLink(value: AppRoute.booking(mine.code)) {
                            Text("View booking")
                        }
                        .buttonStyle(.secondaryCompact)
                    }
                }
            } else if booked == nil, inv.canAsk, mayAsk(inv) {
                part { form(inv) }
            }
            if leadsNowhere(inv) { Similar(code: inv.code) }

            ReportLink(title: "Report this invitation", name: inv.brand.name, subject: .invitation(code: inv.code))
        }
        .padding(20)
        .padding(.bottom, 24)
    }

    /// Open to this member by now, and not kept for others.
    private func mayAsk(_ inv: Invitation) -> Bool { inv.opensAt == nil && (inv.eligibility?.mayRequest ?? true) }

    /// Full, declined, expired or by the brand's invitation alone: others may fit (user decisions 2026-12-25 and 30).
    private func leadsNowhere(_ inv: Invitation) -> Bool {
        inv.isFull || inv.isClosed || ["declined", "expired"].contains(inv.myCollaboration?.status ?? "")
    }

    private func sentWords(_ status: String) -> String {
        switch status {
        case "confirmed": return "You’re booked"
        case "waitlisted": return "You’re on the waitlist"
        default: return "Request sent"
        }
    }

    private struct Fact: Identifiable {
        let label: String
        let value: String
        var hint: String?
        var map: URL?
        var id: String { label }
    }

    private func factList(_ inv: Invitation) -> [Fact] {
        var list: [Fact] = []
        if let type = InvitationText.type(inv.collaborationType) {
            list.append(Fact(label: "Type", value: type, hint: InvitationText.typeHint(inv.collaborationType)))
        }
        if inv.locations.count == 1, let place = inv.locations.first {
            list.append(Fact(label: "Where", value: place.address, map: URL(string: "https://maps.apple.com/?ll=\(place.lat),\(place.lng)")))
        }
        if inv.collaborationType != "attendance" {
            if let days = inv.deliverDays { list.append(Fact(label: "Content due", value: "\(days) days after the visit")) }
            list.append(Fact(label: "Use of the content", value: BookingText.reuse(inv.contentReuse, brand: false)))
        }
        // What the brand asks for is not held against whoever lacks it (user decision 2026-12-30).
        let fits: Bool = inv.eligibility?.eligible ?? true
        if fits, let min = inv.minFollowers, min > 0 {
            list.append(Fact(label: "Minimum reach", value: "\(StandingText.short(min))+"))
        }
        if fits, let status = inv.minStatus { list.append(Fact(label: "Open to", value: status.label)) }
        if inv.guestsAllowed > 0 {
            list.append(Fact(label: "Guests", value: "You plus \(inv.guestsAllowed)"))
        }
        return list
    }

    private func facts(_ inv: Invitation) -> some View {
        let list = factList(inv)
        return VStack(spacing: 0) {
            ForEach(list) { fact in
                if fact.id != list.first?.id { Divider().overlay(theme.border) }
                if let map = fact.map {
                    Button { openURL(map) } label: { row(fact) }
                        .buttonStyle(.plain)
                        .accessibilityHint("Opens Maps")
                } else {
                    part { row(fact) }
                }
            }
        }
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }

    private func row(_ fact: Fact) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 16) {
            Text(fact.label).font(.subheadline).foregroundStyle(theme.fgMuted)
            Spacer(minLength: 8)
            VStack(alignment: .trailing, spacing: 3) {
                Text(fact.value)
                    .displayFont(17, relativeTo: .body)
                    .multilineTextAlignment(.trailing)
                    .foregroundStyle(fact.map == nil ? theme.fg : theme.accent)
                if let hint = fact.hint {
                    Text(hint).font(.footnote).multilineTextAlignment(.trailing).foregroundStyle(theme.fgMuted)
                }
            }
        }
        .padding(16)
        .contentShape(Rectangle())
    }

    private func rewards(_ inv: Invitation) -> some View {
        RewardsSection(rewards: inv.rewards, brand: inv.brand.name)
    }

    @ViewBuilder
    private func eligibility(_ inv: Invitation) -> some View {
        if let mine = inv.myCollaboration, mine.byBrand == true, !["declined", "expired"].contains(mine.status) {
            // Whoever the brand invited need not fit what it asks for.
            note("\(inv.brand.name) invited you.", symbol: "checkmark.seal", color: theme.noticeInk, ground: theme.noticeSoft)
        } else if let e = inv.eligibility {
            // Quiet grey for whoever does not fit, may they ask or not (user decision 2026-12-30).
            // Being eligible is the usual thing and says nothing (user decision 2026-12-30).
            if let words = eligibilityWords(inv, e) {
                let color: Color = e.eligible ? theme.noticeInk : theme.fgMuted
                let ground: Color = e.eligible ? theme.noticeSoft : color.opacity(0.1)
                note(words, symbol: e.eligible ? "checkmark.seal" : "exclamationmark.circle", color: color, ground: ground)
            }
        }
    }

    private func note(_ text: String, symbol: String, color: Color, ground: Color) -> some View {
        Label(text, systemImage: symbol)
            .font(.subheadline)
            .foregroundStyle(color)
            .padding(14)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(ground, in: TokenShape(theme.radius.md))
    }

    private func eligibilityWords(_ inv: Invitation, _ e: Invitation.Eligibility) -> String? {
        guard e.eligible else {
            // Never why: no audience, status or anything else a member might lack (user decision 2026-12-30).
            return e.mayRequest
                ? "The brand is choosing guests personally for this one. You’re welcome to send a request."
                : "This one is by personal invitation from the brand. There’s more waiting for you in Discover."
        }
        if let opens = inv.opensAt { return "Opens to you on \(BookingText.moment(opens))." }
        return inv.earlyAs.map { "As \($0), you have special early access to this invitation." }
    }

    // MARK: - The request form

    @ViewBuilder
    private func form(_ inv: Invitation) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            Text("Choose a date")
                .displayFont(22, relativeTo: .title3)
                .foregroundStyle(theme.fg)
            if inv.slots.isEmpty {
                Text("No dates are open right now.").font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            FlowLayout(spacing: 8) {
                ForEach(inv.slots) { slot in
                    let on = slotId == slot.id
                    Button {
                        slotId = slot.id
                        party = 1
                    } label: {
                        VStack(alignment: .leading, spacing: 2) {
                            Text(slot.label)
                                .displayFont(15, relativeTo: .subheadline)
                            Text(line(slot, inv))
                                .font(.caption)
                                .opacity(0.8)
                        }
                        .padding(.horizontal, 14)
                        .padding(.vertical, 10)
                        .choiceGlass(TokenShape(theme.radius.md), on: on)
                    }
                    .buttonStyle(.plain)
                    .opacity(slot.remaining == 0 && !on ? 0.6 : 1)
                    .accessibilityAddTraits(on ? .isSelected : [])
                }
            }
            if let hint = slotHint(inv) { Text(hint).font(.footnote).foregroundStyle(theme.fgMuted) }
        }

        let maxParty = inv.slots.first(where: { $0.id == slotId })?.partySizeMax ?? inv.guestsAllowed + 1
        if maxParty > 1 {
            // Additional guests, 0 to the number allowed; the party is you plus them.
            HStack {
                Text("Additional guests").font(.subheadline).foregroundStyle(theme.fg)
                Spacer()
                Stepper("\(party - 1)", value: $party, in: 1...maxParty)
                    .fixedSize()
                    .foregroundStyle(theme.fg)
            }
        }

        if needsPlace(inv) {
            VStack(alignment: .leading, spacing: 8) {
                Text("Location").font(.subheadline).foregroundStyle(theme.fg)
                FlowLayout(spacing: 8) {
                    ForEach(inv.locations) { place in
                        let on = locationId == place.id
                        Button {
                            locationId = place.id
                        } label: {
                            Text(place.name)
                                .controlLabel(size: 11)
                                .padding(.horizontal, 14)
                                .frame(height: 40)
                                .choiceGlass(TokenShape(theme.radius.control), on: on)
                        }
                        .buttonStyle(.plain)
                    }
                }
            }
        }

        FilledField("A note to the brand", multiline: true) {
            TextField("Say hello, and why you would be a good fit.", text: $note, axis: .vertical)
                .lineLimit(3...8)
                .padding(.vertical, 12)
                .onChange(of: note) { if note.count > 500 { note = String(note.prefix(500)) } }
        }
        if let sendError {
            FormMessage(sendError)
        }
    }

    private func requestBar(_ inv: Invitation) -> some View {
        Button {
            Task { await request(inv) }
        } label: {
            if sending { ProgressView().tint(theme.actionFg) } else { Text(waits(inv) ? "Join the waitlist" : booksAtOnce(inv) ? "Book a spot" : "Request a spot") }
        }
        .buttonStyle(.primary)
        .disabled(!canRequest(inv) || sending)
        .padding(.horizontal, 20)
        .padding(.vertical, 12)
        .background(.bar)
    }

    private func canRequest(_ inv: Invitation) -> Bool {
        slotId != nil && (!needsPlace(inv) || locationId != nil) && mayAsk(inv)
    }

    private func chosen(_ inv: Invitation) -> Invitation.Slot? { inv.slots.first { $0.id == slotId } }
    /// A full date has a waitlist.
    private func waits(_ inv: Invitation) -> Bool { chosen(inv).map { $0.remaining <= 0 } ?? false }
    /// Some are booked without waiting for an answer.
    private func booksAtOnce(_ inv: Invitation) -> Bool { chosen(inv)?.instantBook == true && !waits(inv) }
    /// Several places to choose from; one for tonight is at one address.
    private func needsPlace(_ inv: Invitation) -> Bool { inv.locations.count > 1 && chosen(inv)?.locationId == nil }

    private func slotHint(_ inv: Invitation) -> String? {
        if waits(inv) { return "This date is full. We tell you as soon as a place opens up." }
        return booksAtOnce(inv) ? "Booked at once, without waiting for an answer." : nil
    }

    private func line(_ slot: Invitation.Slot, _ inv: Invitation) -> String {
        var parts = [slot.remaining > 0 ? "\(slot.remaining) left" : "Full"]
        if slot.instantBook, !slot.isTonight { parts.append("Instant Book") }
        if let id = slot.locationId, inv.locations.count > 1, let place = inv.locations.first(where: { $0.id == id }) { parts.append(place.name) }
        return parts.joined(separator: " · ")
    }

    // MARK: - Loading and sending

    private func load() async {
        do {
            invitation = try await InvitationsAPI.show(code, session: session)
            failure = nil
            // A single open date is chosen for you (user decision 2026-12-19).
            if slotId == nil, let slots = invitation?.slots, slots.count == 1 {
                slotId = slots[0].id
            }
        } catch {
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
            let body = RequestBody(slotId: slotId, partySize: party, note: note.isEmpty ? nil : note, locationId: chosen(inv)?.locationId ?? locationId)
            let booking = try await InvitationsAPI.request(inv.code, body: body, session: session)
            booked = booking.code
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
    var title = "What you receive"

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(title).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            ForEach(rewards, id: \.self) { reward in
                Card {
                    VStack(alignment: .leading, spacing: 6) {
                        Text(InvitationText.reward(reward.type))
                            .displayFont(17, relativeTo: .headline)
                            .foregroundStyle(theme.fg)
                        Text(reward.details).font(.subheadline).foregroundStyle(theme.fgMuted)
                        if reward.type == "custom" {
                            Text("Agreed directly between you and \(brand). \(AppConfig.displayName) is not part of any payment.")
                                .font(.footnote).foregroundStyle(theme.fgSubtle)
                        }
                        if reward.type == "gift_card" {
                            Text("Issued and honoured by \(brand).")
                                .font(.footnote).foregroundStyle(theme.fgSubtle)
                        }
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                }
            }
        }
    }
}
