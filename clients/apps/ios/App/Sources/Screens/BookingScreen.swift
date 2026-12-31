import DesignSystem
import SwiftUI

/// A booking, for both sides (user decision 2026-12-30, picture 2A; the web's `BookingScreen`):
/// the title, the date and the status on the photo, then who it is with, what there is to do,
/// and the same four answers as on the invitation. The server decides the actions
/// (`available_actions`); whatever the conversation shows leads there afterwards.
struct BookingScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Environment(\.openRoute) private var openRoute
    @Environment(InboxBadge.self) private var badge: InboxBadge?
    let code: String
    @Binding var showsCard: Bool
    /// A button in a list opened it for this.
    var step: BookingStep?

    @State private var booking: Booking?
    @State private var failure: String?
    @State private var notice: String?
    @State private var working = false
    @State private var confirmsCancel = false
    @State private var confirmsComplete = false
    @State private var choosesDate = false
    @State private var delivering = false
    /// The iPhone's own form for a new event.
    @State private var addsToCalendar = false
    /// "I was there": the creator objects to a no-show.
    @State private var objecting = false
    /// A brand sending advertisement content back.
    @State private var sendingBack = false
    @State private var givesAddress = false
    @State private var hasStepped = false

    var body: some View {
        ScrollViewReader { reader in
            page
                .background(theme.bg)
                .toolbar { toolbar }
                .task {
                    await load()
                    await take(reader)
                }
                .refreshable { await load() }
        }
        .modifier(BookingSheets(booking: booking, addsToCalendar: $addsToCalendar, sendingBack: $sendingBack, objecting: $objecting, delivering: $delivering, givesAddress: $givesAddress,
                                send: { action, body, done in await perform(action, body: body, done: done) }, address: { await give($0) }, failure: { failure }))
    }

    @ViewBuilder
    private var page: some View {
        if booking == nil, let failure {
            PageScrollView { FormMessage(failure).padding(20) }.topGlass()
        } else {
            PhotoPage(photos: booking?.offer.imageURLs ?? [], isReady: booking != nil, title: booking?.offer.title ?? "", tag: tag, eyebrow: whose, facts: booking.map(facts) ?? []) {
                if let booking { content(booking) }
            }
        }
    }

    private var whose: String {
        [booking?.brand.name, InvitationText.type(booking?.offer.collaborationType)].compactMap { $0 }.joined(separator: " · ")
    }

    private func facts(_ c: Booking) -> [PhotoCard.Fact] {
        // The date is off the photo (user decision 2026-12-30): its tile stands right below.
        var out: [PhotoCard.Fact] = c.isGift ? [.init(c.when, systemImage: "gift")] : []
        if c.isRemote {
            out.append(.init(tr("Remote"), systemImage: "point.topleft.down.to.point.bottomright.curvepath"))
        } else if let place = c.location {
            out.append(.init(place.label ?? place.address, systemImage: "mappin.and.ellipse"))
        }
        if !c.isGift, let gives = c.offer.rewards, !gives.isEmpty {
            out.append(.init(gives.map { InvitationText.reward($0.type) }.joined(separator: " + "), systemImage: "gift"))
        }
        return out
    }

    private var tag: AnyView? {
        booking.map { AnyView(PhotoTag(BookingText.status($0.status), tone: BookingText.tone($0.status))) }
    }

    @ToolbarContentBuilder
    private var toolbar: some ToolbarContent {
        ToolbarItem(placement: .topBarTrailing) {
            // Nothing to open yet while the brand can still start it; at the page's foot once it is over.
            if let booking, !booking.isOver, !booking.can("start_conversation") {
                NavigationLink(value: AppRoute.thread(code)) { Image(systemName: "bubble.left.and.bubble.right") }
                    .accessibilityLabel(tr("Conversation"))
            }
        }
    }

    @ViewBuilder
    private func content(_ c: Booking) -> some View {
        part { person(c) }
        part { questions(c) }
        if let notice { Notice(notice, tone: .notice) }
        if let failure { FormMessage(failure) }
        part { buttons(c) }
        part { tiles(c) }
        if let gift = c.gift, ["confirmed", "completed"].contains(c.status) {
            part {
                GiftCard(booking: c, gift: gift, working: working, address: { givesAddress = true }) { action, body, done in
                    await perform(action, body: body, done: done)
                }
            }
        }
        part { details(c) }
        part { texts(c) }
        // Nothing came of it: what else there is (user decision 2026-12-25).
        if !c.isBrandSide, ["declined", "expired"].contains(c.status) { Similar(code: c.offer.code) }
        part { controls(c) }
        if c.isOver { part { conversation(c) } }
    }

    // MARK: - Sections

    private func person(_ c: Booking) -> some View {
        c.isBrandSide
            ? PersonLine(name: c.creatorName, image: c.otherImage, elite: c.otherIsElite, detail: StandingText.audience(c.creator.followers), platforms: c.creator.platforms ?? [], badge: c.creator.badge, username: c.creator.handle)
            : PersonLine(name: c.brand.name, image: c.otherImage, rating: c.brand.rating, username: c.brand.username)
    }

    /// What the page was opened for comes before the facts.
    @ViewBuilder
    private func questions(_ c: Booking) -> some View {
        VStack(alignment: .leading, spacing: 16) {
            if c.asks {
                BookingQuestions(booking: c, working: working) { action, body, done in
                    await perform(action, body: body, done: done)
                } object: {
                    objecting = true
                }
            }
            if c.walkIn == true, c.can("accept") { Notice(tr("A walk-in at \(c.otherName)"), tone: .warning) }
            if c.beenBefore == true, c.can("accept") {
                Notice(tr("\(c.creatorName) has already been to you on this invitation, and asks for another date."), tone: .warning)
            }
            if let words = asked(c) { Notice(words, tone: .neutral) }
            // The note that came with the request or the invitation: both sides see it.
            if let words = c.introNote, !words.isEmpty {
                Card {
                    VStack(alignment: .leading, spacing: 8) {
                        Text(tr("A note from \(c.initiatedBy == "brand" ? c.brand.name : c.creatorName)"))
                            .controlLabel(size: 11)
                            .foregroundStyle(theme.fgMuted)
                        Text(words).foregroundStyle(theme.fg)
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                }
            }
            if let reschedule = c.reschedule { part { rescheduleCard(c, reschedule) } }
        }
    }

    /// How the last time they asked ended, for the brand alone.
    private func asked(_ c: Booking) -> String? {
        switch c.askedBefore {
        case "declined": return tr("You have declined \(c.creatorName) for this invitation before.")
        case "late_cancel": return tr("\(c.creatorName) cancelled late the last time.")
        case "no_show": return tr("\(c.creatorName) didn’t come the last time.")
        default: return nil
        }
    }

    private func tiles(_ c: Booking) -> some View {
        var facts: [Fact] = []
        if let gift = c.gift {
            facts.append(Fact(tr("Handover"), systemImage: "gift", value: gift.label))
        } else {
            let time: String? = c.slot == nil ? nil : c.time
            let people: String? = c.partySize > 1 ? time.map { tr("\($0) for \(c.partySize)") } : time
            let calendar: AnyView? = c.calendar == nil ? nil : AnyView(
                Button { addsToCalendar = true } label: { Label(tr("Calendar"), systemImage: "calendar.badge.plus").labelStyle(.titleAndIcon) }
                    .buttonStyle(.secondaryCompact)
                    .accessibilityLabel(tr("Add to calendar"))
            )
            facts.append(Fact(tr("When"), systemImage: "calendar", value: c.slot.map { BookingText.day($0.startsAt, anyTime: $0.anyTime) } ?? tr("Date to be confirmed"), detail: people, action: calendar))
        }
        if c.isRemote {
            facts.append(AgreedFacts.remote)
        } else if let place = c.location {
            facts.append(AgreedFacts.place(place.label ?? place.address, lat: place.lat, lng: place.lng, address: place.address))
        }
        facts.append(AgreedFacts.receive(c.offer.rewards ?? [], brand: c.isBrandSide))
        let due: String? = c.deliverFlexible == true ? nil : c.deliverBy.map { tr("By \(BookingText.day($0))") }
        facts.append(AgreedFacts.create(type: c.offer.collaborationType, summary: c.offer.contentSummary, days: c.offer.deliverDays, brand: c.isBrandSide, due: due))
        return FactTiles(facts)
    }

    /// What it was opened for, right below who it is with.
    @ViewBuilder
    private func buttons(_ c: Booking) -> some View {
        VStack(spacing: 12) {
            if c.can("pass") || c.showsCard {
                Button { showsCard = true } label: { Label(tr("Open card"), systemImage: "person.text.rectangle") }.buttonStyle(.primary)
            }
            // In place of the card, with a brand that has no place of its own.
            if c.can("start") {
                Button { Task { await perform("start", done: tr("Started. Enjoy it!")) } } label: { Label(tr("Start"), systemImage: "play") }.buttonStyle(.primary)
            }
            if c.can("accept") {
                HStack(spacing: 12) {
                    Button("Accept") { Task { await perform("accept", done: tr("Booking confirmed")) } }.buttonStyle(.primary)
                    if c.can("decline") { decline }
                }
            } else if c.can("decline") {
                decline
            }
            if c.can("deliver") {
                Button { delivering = true } label: { Label(c.changes?.open == true ? tr("Resubmit delivery") : tr("Deliver content"), systemImage: "paperplane") }.buttonStyle(.primary)
            }
            if c.can("complete") { part { complete(c) } }
            if c.can("request_changes") {
                // A review is the creator's own opinion: only something agreed can be missing.
                Button(c.contentApproval == true ? tr("Request changes") : tr("Something is missing")) { sendingBack = true }.buttonStyle(.secondary)
            }
            // Over, and the brand lets creators come again (user decision 2026-12-31).
            if c.mayAskAgain == true {
                NavigationLink(value: AppRoute.invitation(c.offer.code)) { Text(tr("Request again")) }.buttonStyle(.primary)
            }
            if let by = c.answerBy {
                Text(c.can("accept") ? tr("Answer by \(BookingText.moment(by))") : tr("They answer by \(BookingText.moment(by))"))
                    .font(.subheadline)
                    .foregroundStyle(theme.fgMuted)
            }
        }
        .frame(maxWidth: .infinity)
        .disabled(working)
    }

    private var decline: some View {
        Button(tr("Decline")) { Task { await perform("decline", done: tr("Declined")) } }.buttonStyle(.secondary)
    }

    /// At any time from the check-in on (user decision 2026-12-30).
    @ViewBuilder
    private func complete(_ c: Booking) -> some View {
        if c.status == "delivered" {
            Button { Task { await perform("complete", done: tr("Booking completed")) } } label: {
                Label(c.contentApproval == true ? tr("Approve and complete") : tr("Complete booking"), systemImage: "checkmark")
            }
            .buttonStyle(.primary)
        } else {
            Button { confirmsComplete = true } label: { Label(tr("Complete booking"), systemImage: "checkmark") }
                .buttonStyle(.secondary)
                .confirmationDialog(tr("Complete this booking?"), isPresented: $confirmsComplete, titleVisibility: .visible) {
                    Button(tr("Complete booking")) { Task { await perform("complete", done: tr("Booking completed")) } }
                    Button(tr("Not yet"), role: .cancel) {}
                } message: {
                    if c.delivery == nil { Text(tr("\(c.otherName) hasn’t delivered anything yet. Completing it now means you’re happy as it is.")) }
                }
        }
    }

    @ViewBuilder
    private func details(_ c: Booking) -> some View {
        VStack(alignment: .leading, spacing: 20) {
            if let changes = c.changes, changes.open {
                Notice(changes.note, title: c.isBrandSide ? tr("You asked for changes") : c.contentApproval == true ? tr("\(c.brand.name) asked for changes") : tr("\(c.brand.name) says something is missing"), tone: .warning)
            }
            if !c.isBrandSide { TextBlock.brief(c.offer.brief, c.offer.languages) }
            if c.isAd { part { adCard } }
            if let delivery = c.delivery { DeliveryCard(booking: c, delivery: delivery).id(BookingStep.delivery) }
            if c.can("rate") || c.rating.myStars != nil || c.rating.theirStars != nil {
                RatingCard(booking: c, working: working) { stars, comment in
                    await perform("rating", body: RatingBody(stars: stars, comment: comment), done: tr("Thanks for rating"), staysHere: true)
                }
                .id(BookingStep.rate)
            }
            if let rewards = c.offer.rewards, !rewards.isEmpty, !AgreedFacts.fits(rewards) {
                RewardsSection(rewards: rewards, brand: c.brand.name, title: c.isBrandSide ? tr("They receive") : tr("What you receive"))
            }
        }
    }

    /// Read as it stands, nothing to unfold (user decision 2026-12-30). A brand has what it
    /// asked for beside what was delivered, once there is something.
    private func texts(_ c: Booking) -> some View {
        VStack(alignment: .leading, spacing: 20) {
            if c.isBrandSide, c.delivery == nil { TextBlock.brief(c.offer.brief, c.offer.languages, title: tr("What you asked for")) }
            if let description = c.offer.description, !description.isEmpty { TextBlock(title: tr("About"), text: description) }
            if let by = c.checkedInBy { FoldRows([.init(tr("Scanned by"), value: by)]) }
        }
    }

    /// Buttons at the page's foot, never small links (user decision 2026-12-30).
    @ViewBuilder
    private func controls(_ c: Booking) -> some View {
        VStack(spacing: 12) {
            if c.can("reschedule"), c.reschedule == nil, !c.rescheduleOptions.isEmpty {
                Button { choosesDate = true } label: { Label(tr("Propose another date"), systemImage: "calendar") }
                    .buttonStyle(.secondary)
                    .confirmationDialog(tr("Propose another date"), isPresented: $choosesDate, titleVisibility: .visible) {
                        ForEach(c.rescheduleOptions) { option in
                            Button(option.label) { Task { await perform("reschedule", body: RescheduleBody(slotId: option.id), done: tr("New date proposed")) } }
                        }
                    } message: {
                        Text(tr("The other side accepts or declines. Until then your booking stays as it is."))
                    }
            }
            if c.can("start_conversation") {
                Button {
                    // Straight into the chat (user decision 2026-12-23).
                    Task { if await perform("conversation", body: Empty(), done: nil, staysHere: true) { openRoute(.thread(code)) } }
                } label: {
                    Label(tr("Write to \(c.otherName.split(separator: " ").first.map(String.init) ?? c.otherName) first"), systemImage: "bubble.left.and.bubble.right")
                }
                .buttonStyle(.secondary)
            }
            if c.can("cancel") { part { cancel(c) } }
        }
        .disabled(working)
    }

    private func cancel(_ c: Booking) -> some View {
        // One's own question is taken back, a booking is cancelled.
        let withdrawing: Bool = c.status == "requested" || c.status == "waitlisted"
        return Button { confirmsCancel = true } label: { Label(withdrawing ? tr("Withdraw request") : tr("Cancel this booking"), systemImage: "xmark") }
            .buttonStyle(.secondary)
            .confirmationDialog(withdrawing ? tr("Withdraw this request?") : tr("Cancel this booking?"), isPresented: $confirmsCancel, titleVisibility: .visible) {
                Button(withdrawing ? tr("Yes, withdraw") : tr("Yes, cancel"), role: .destructive) {
                    Task { await perform("cancel", done: withdrawing ? tr("Withdrawn") : tr("Booking cancelled")) }
                }
                Button(tr("Keep it"), role: .cancel) {}
            } message: {
                if c.cancelsLate == true {
                    Text(c.isBrandSide
                        ? tr("It is less than 24 hours until the visit, so this counts as a late cancellation.")
                        : tr("It is less than 24 hours until the visit, so this counts as a late cancellation. 3 of them within a year count as a no-show."))
                }
            }
    }

    /// What is over has it at the very end (user decision 2026-12-30).
    private func conversation(_ c: Booking) -> some View {
        VStack(spacing: 10) {
            NavigationLink(value: AppRoute.thread(code)) { Label(tr("Open conversation"), systemImage: "bubble.left.and.bubble.right") }.buttonStyle(.secondary)
            if let until = c.conversationUntil {
                Text(tr("Until \(BookingText.day(until)). Only the two of you see this page."))
                    .font(.subheadline)
                    .multilineTextAlignment(.center)
                    .foregroundStyle(theme.fgMuted)
            }
        }
        .frame(maxWidth: .infinity)
    }

    private func rescheduleCard(_ c: Booking, _ r: Booking.Reschedule) -> some View {
        AskCard(r.byMe ? tr("You proposed \(r.label). Waiting for an answer.") : tr("\(c.otherName) proposed \(r.label).")) {
            HStack(spacing: 12) {
                if c.can("accept_reschedule") {
                    Button(tr("Accept new date")) { Task { await perform("reschedule/accept", done: tr("Booking moved")) } }.buttonStyle(.primary)
                }
                if c.can("decline_reschedule") || c.can("withdraw_reschedule") {
                    Button(c.can("withdraw_reschedule") ? tr("Withdraw") : tr("Keep current date")) {
                        Task { await perform("reschedule/decline", done: tr("Date kept")) }
                    }
                    .buttonStyle(.secondary)
                }
            }
            .disabled(working)
        }
    }

    /// What the law asks of the creator, until the content is delivered (user decision 2026-12-25).
    private var adCard: some View {
        Card {
            HStack(alignment: .firstTextBaseline, spacing: 14) {
                Image(systemName: "megaphone").foregroundStyle(theme.accent).accessibilityHidden(true)
                VStack(alignment: .leading, spacing: 6) {
                    Text(tr("This is advertising")).displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg)
                    Text(tr("You get something for this content, so by law it’s an ad. Write “Ad” or “Advertisement” at the very beginning, in the language of the post, and switch on the platform’s own label for paid partnerships."))
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }

    // MARK: - Loading and actions

    private func load() async {
        do {
            booking = try await BookingsAPI.show(code, session: session)
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    /// Once: what the button in the list was for.
    private func take(_ reader: ScrollViewProxy) async {
        guard let step, !hasStepped, booking != nil else { return }
        hasStepped = true
        if step == .deliver {
            delivering = true
        } else {
            try? await Task.sleep(for: .milliseconds(450))
            withAnimation { reader.scrollTo(step, anchor: .center) }
        }
    }

    @discardableResult
    private func perform(_ action: String, done: String? = nil) async -> Bool {
        await perform(action, body: Empty(), done: done)
    }

    /// Runs an action; the answer is the booking as it is now. True when it worked. What the
    /// conversation shows leads there, a no and a cancellation too (user decisions 2026-12-30
    /// and 31; the web's `posted`).
    @discardableResult
    private func perform(_ action: String, body: some Encodable & Sendable, done: String?, staysHere: Bool = false) async -> Bool {
        working = true
        failure = nil
        notice = nil
        defer { working = false }
        do {
            let now = try await BookingsAPI.post(action, on: code, body: body, session: session)
            booking = now
            delivering = false
            sendingBack = false
            objecting = false
            if !staysHere {
                openRoute(.thread(code))
            } else {
                notice = done
            }
            return true
        } catch {
            session.handle(error)
            failure = error.localizedDescription
            return false
        }
    }

    /// The address a gift goes to; what went wrong, or nil.
    private func give(_ address: GiftAddressBody) async -> String? {
        do {
            booking = try await BookingsAPI.giveAddress(address, to: code, session: session)
            givesAddress = false
            openRoute(.thread(code))
            return nil
        } catch {
            session.handle(error)
            return error.localizedDescription
        }
    }
}

/// The sheets of a booking's page, apart from it: as one type the page would be too large.
private struct BookingSheets: ViewModifier {
    let booking: Booking?
    @Binding var addsToCalendar: Bool
    @Binding var sendingBack: Bool
    @Binding var objecting: Bool
    @Binding var delivering: Bool
    @Binding var givesAddress: Bool
    let send: @MainActor (String, any Encodable & Sendable, String?) async -> Bool
    let address: @MainActor (GiftAddressBody) async -> String?
    let failure: @MainActor () -> String?

    func body(content: Content) -> some View {
        content
            .sheet(isPresented: $addsToCalendar) {
                if let visit = booking?.calendar { CalendarEditor(visit: visit) { addsToCalendar = false }.ignoresSafeArea() }
            }
            .sheet(isPresented: $sendingBack) {
                if let booking {
                    ChangesSheet(creator: booking.creatorName, missing: booking.contentApproval != true) { note in
                        _ = await send("changes", ChangesBody(note: note), tr("Sent back for changes"))
                    }
                }
            }
            .sheet(isPresented: $objecting) {
                if let booking {
                    ObjectionSheet(brand: booking.brand.name) { note in _ = await send("objection", AnswerBody(note: note), tr("Sent. We’ll look into it.")) }
                }
            }
            .sheet(isPresented: $delivering) {
                if let booking {
                    DeliverySheet(booking: booking) { body in await send("delivery", body, tr("Delivery sent")) ? nil : failure() }
                }
            }
            .sheet(isPresented: $givesAddress) {
                if let booking { GiftAddressSheet(booking: booking, save: address) }
            }
    }
}

/// What the creator should change, or what is missing from a review.
struct ChangesSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let creator: String
    /// A review: only something agreed can be missing, the opinion stays the creator's.
    let missing: Bool
    let send: @MainActor (String) async -> Void
    @State private var note = ""
    @State private var sending = false

    private var words: String { note.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    Text(missing
                        ? tr("Tell \(creator) what you agreed on is missing, for example a link. The opinion itself stays theirs.")
                        : tr("Tell \(creator) what to change. The booking goes back to them to resubmit."))
                        .foregroundStyle(theme.fgMuted)
                    LongField(missing ? tr("What is missing?") : tr("What should change?"), text: $note, limit: 1000)
                    Button(tr("Send back")) {
                        Task {
                            sending = true
                            await send(words)
                            sending = false
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(sending || words.count < 3)
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(missing ? tr("Something is missing") : tr("Request changes"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
    }
}
