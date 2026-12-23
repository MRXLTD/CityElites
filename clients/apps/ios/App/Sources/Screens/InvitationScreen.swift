import DesignSystem
import SwiftUI

/// One invitation (the web's drawer over Discover): photos, what you
/// receive, whether you are eligible, and the request form: a date, party
/// size, the place when there are several, and a note.
struct InvitationScreen: View {
    @Environment(\.theme) private var theme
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
    @State private var booked: String?

    var body: some View {
        PageScrollView {
            if let invitation {
                content(invitation)
            } else if let failure {
                FormMessage(failure).padding(20)
            } else {
                ProgressView().padding(.top, 60)
            }
        }
        .background(theme.bg)
        .navigationBarTitleDisplayMode(.inline)
        .safeAreaInset(edge: .bottom) {
            if let invitation, invitation.myCollaboration == nil, booked == nil {
                requestBar(invitation)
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
                        if let badge = inv.brand.badge {
                            Image(systemName: "crown.fill").accessibilityLabel(badge.label)
                        }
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
            // reach and guests, what you receive.
            eligibility(inv)

            if let description = inv.description, !description.isEmpty {
                Text(description)
                    .foregroundStyle(theme.fgMuted)
            }

            facts(inv)
            rewards(inv)

            if let mine = inv.myCollaboration {
                Card {
                    HStack {
                        VStack(alignment: .leading, spacing: 8) {
                            Text(booked == nil ? "Your request" : "Request sent").controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                            Pill(BookingText.status(mine.status), tone: BookingText.tone(mine.status))
                        }
                        Spacer(minLength: 12)
                        NavigationLink(value: AppRoute.booking(mine.code)) {
                            Text("View booking")
                        }
                        .buttonStyle(.secondaryCompact)
                    }
                }
            } else if booked == nil, inv.eligibility?.mayRequest ?? true {
                form(inv)
            }
        }
        .padding(20)
        .padding(.bottom, 24)
    }

    @ViewBuilder
    private func facts(_ inv: Invitation) -> some View {
        let reach = (inv.minFollowers ?? 0) > 0
        if reach || inv.guestsAllowed > 0 {
            VStack(spacing: 0) {
                if let min = inv.minFollowers, min > 0 {
                    row("Minimum reach", "\(StandingText.short(min))+")
                }
                if inv.guestsAllowed > 0 {
                    if reach { Divider().overlay(theme.border) }
                    row("Guests", "You plus \(inv.guestsAllowed)")
                }
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        }
    }

    private func row(_ label: String, _ value: String) -> some View {
        HStack(spacing: 16) {
            Text(label).font(.subheadline).foregroundStyle(theme.fgMuted)
            Spacer(minLength: 8)
            Text(value)
                .displayFont(17, relativeTo: .body)
                .multilineTextAlignment(.trailing)
                .foregroundStyle(theme.fg)
        }
        .padding(16)
    }

    private func rewards(_ inv: Invitation) -> some View {
        RewardsSection(rewards: inv.rewards, brand: inv.brand.name)
    }

    @ViewBuilder
    private func eligibility(_ inv: Invitation) -> some View {
        if let e = inv.eligibility {
            let text = e.eligible
                ? "You’re eligible."
                : (inv.ineligibleReasons + (e.mayRequest ? ["You can still send a request."] : [])).joined(separator: " ")
            Label(text, systemImage: e.eligible ? "checkmark.seal" : "exclamationmark.circle")
                .font(.subheadline)
                .foregroundStyle(e.eligible ? theme.accent : theme.negative)
                .padding(14)
                .frame(maxWidth: .infinity, alignment: .leading)
                .background((e.eligible ? theme.accent : theme.negative).opacity(0.1), in: TokenShape(theme.radius.md))
        }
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
                            Text(BookingText.slot(slot.startsAt, anyTime: slot.anyTime))
                                .displayFont(15, relativeTo: .subheadline)
                            Text((slot.remaining > 0 ? "\(slot.remaining) left" : "Full") + (slot.instantBook ? " · Instant Book" : ""))
                                .font(.caption)
                                .opacity(0.8)
                        }
                        .padding(.horizontal, 14)
                        .padding(.vertical, 10)
                        .foregroundStyle(on ? theme.actionFg : theme.fg)
                        .background(on ? theme.action : Color.clear, in: TokenShape(theme.radius.md))
                        .overlay { if !on { TokenShape(theme.radius.md).strokeBorder(theme.borderStrong, lineWidth: 1) } }
                    }
                    .buttonStyle(.plain)
                    .disabled(slot.remaining == 0)
                    .opacity(slot.remaining == 0 ? 0.5 : 1)
                    .accessibilityAddTraits(on ? .isSelected : [])
                }
            }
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

        if inv.locations.count > 1 {
            VStack(alignment: .leading, spacing: 8) {
                Text("Location").font(.subheadline).foregroundStyle(theme.fg)
                FlowLayout(spacing: 8) {
                    ForEach(inv.locations) { place in
                        let on = locationId == place.id
                        Button {
                            locationId = place.id
                        } label: {
                            Text(place.city ?? place.address)
                                .controlLabel(size: 11)
                                .padding(.horizontal, 14)
                                .frame(height: 40)
                                .foregroundStyle(on ? theme.actionFg : theme.fg)
                                .background(on ? theme.action : Color.clear, in: TokenShape(theme.radius.control))
                                .overlay { if !on { TokenShape(theme.radius.control).strokeBorder(theme.borderStrong, lineWidth: 1) } }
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
            if sending { ProgressView().tint(theme.actionFg) } else { Text("Request a spot") }
        }
        .buttonStyle(.primary)
        .disabled(!canRequest(inv) || sending)
        .padding(.horizontal, 20)
        .padding(.vertical, 12)
        .background(.bar)
    }

    private func canRequest(_ inv: Invitation) -> Bool {
        slotId != nil && (inv.locations.count < 2 || locationId != nil) && (inv.eligibility?.mayRequest ?? true)
    }

    // MARK: - Loading and sending

    private func load() async {
        do {
            invitation = try await InvitationsAPI.show(code, session: session)
            failure = nil
            // A single open date is chosen for you (user decision 2026-12-19).
            if slotId == nil, let slots = invitation?.slots, slots.count == 1, slots[0].remaining > 0 {
                slotId = slots[0].id
            }
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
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
            booked = booking.code
            await load()
        } catch {
            session.handle(error)
            sendError = (error as? APIError)?.message ?? error.localizedDescription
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
