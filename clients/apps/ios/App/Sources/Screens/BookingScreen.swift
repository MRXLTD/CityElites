import DesignSystem
import SwiftUI

/// One booking (the web's /bookings/CXXXX), laid out like the invitation it
/// came from (user decision 2026-12-18): photos, brand and title, status,
/// when / where / guests / type, what to do next, then the invitation's
/// words and what you receive. No eligibility, date picker, note or
/// timeline. The server decides the actions (`available_actions`).
struct BookingScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Environment(\.openURL) private var openURL
    @Environment(\.openRoute) private var openRoute
    let code: String
    @Binding var showsCard: Bool

    @State private var booking: Booking?
    @State private var failure: String?
    @State private var notice: String?
    @State private var working = false
    @State private var confirmsCancel = false
    @State private var choosesDate = false
    @State private var delivering = false
    /// "I was there": the creator objects to a no-show.
    @State private var objecting = false
    /// A brand sending advertisement content back.
    @State private var sendingBack = false

    var body: some View {
        PageScrollView {
            if let booking {
                content(booking)
            } else if let failure {
                FormMessage(failure).padding(20)
            } else {
                ProgressView().padding(.top, 60)
            }
        }
        .topGlass()
        .background(theme.bg)
        // The title is the page's own large heading; the bar keeps Back and the status.
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) {
                // Nothing to open yet while the brand can still start it.
                if booking?.can("start_conversation") != true {
                    NavigationLink(value: AppRoute.thread(code)) {
                        Image(systemName: "bubble.left.and.bubble.right")
                    }
                    .accessibilityLabel("Conversation")
                }
            }
        }
        .task { await load() }
        .refreshable { await load() }
        .sheet(isPresented: $sendingBack) {
            if let booking {
                ChangesSheet(creator: booking.creatorName, missing: booking.contentApproval != true) { note in
                    await perform("changes", body: ChangesBody(note: note), done: "Sent back for changes")
                }
            }
        }
        .sheet(isPresented: $objecting) {
            if let booking {
                ObjectionSheet(brand: booking.brand.name) { note in
                    await perform("objection", body: AnswerBody(note: note), done: "Sent. We’ll look into it.")
                }
            }
        }
        .sheet(isPresented: $delivering) {
            if let booking {
                DeliverySheet(booking: booking) { url, note in
                    await perform("delivery", body: DeliveryBody(url: url, note: note, adLabelled: true), done: "Delivery sent")
                }
            }
        }
    }

    @ViewBuilder
    private func content(_ c: Booking) -> some View {
        VStack(alignment: .leading, spacing: 22) {
            PhotoCarousel(images: c.offer.imageURLs, seed: c.id)
                .aspectRatio(16 / 9, contentMode: .fit)
                .clipShape(TokenShape(theme.radius.lg))

            VStack(alignment: .leading, spacing: 10) {
                if !c.isBrandSide {
                    NavigationLink(value: AppRoute.profile(c.brand.username)) {
                        HStack(spacing: 6) {
                            Text(c.brand.name)
                            Image(systemName: "chevron.right")
                        }
                        .controlLabel(size: 11)
                        .foregroundStyle(theme.accent)
                    }
                    .buttonStyle(.plain)
                }
                Text(c.offer.title)
                    .displayFont(28)
                    .foregroundStyle(theme.fg)
                Pill(BookingText.status(c.status), tone: BookingText.tone(c.status))
            }

            // What the page was opened for comes first.
            if c.asks {
                BookingQuestions(booking: c, working: working) { action, body, done in
                    await perform(action, body: body, done: done)
                } object: {
                    objecting = true
                }
            }

            if c.isBrandSide { part { creatorCard(c) } }

            // The note that came with the request or the invitation: both sides see it.
            if let words = c.introNote, !words.isEmpty {
                VStack(alignment: .leading, spacing: 8) {
                    Text("A note from \(c.initiatedBy == "brand" ? c.brand.name : c.creatorName)")
                        .controlLabel(size: 11)
                        .foregroundStyle(theme.fgMuted)
                    Text(words).foregroundStyle(theme.fg)
                }
            }

            part { facts(c) }

            if c.beenBefore == true, c.can("accept") {
                Text("\(c.creatorName) has already been to you on this invitation, and asks for another date.")
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
            if let notice {
                Label(notice, systemImage: "checkmark.circle")
                    .font(.subheadline)
                    .foregroundStyle(theme.positive)
            }
            if let failure {
                FormMessage(failure)
            }
            if let reschedule = c.reschedule {
                part { rescheduleCard(c, reschedule) }
            }
            if let changes = c.changes, changes.open {
                Card {
                    VStack(alignment: .leading, spacing: 6) {
                        Text(c.isBrandSide ? "You asked for changes" : c.contentApproval == true ? "\(c.brand.name) asked for changes" : "\(c.brand.name) says something is missing")
                            .displayFont(17, relativeTo: .headline)
                            .foregroundStyle(theme.fg)
                        Text(changes.note).font(.subheadline).foregroundStyle(theme.fgMuted)
                    }
                }
            }
            if c.isAd { part { adCard } }
            if let delivery = c.delivery {
                part { deliveryCard(c, delivery) }
            }

            part { actions(c) }

            if c.can("rate") || c.rating.myStars != nil || c.rating.theirStars != nil {
                RatingCard(booking: c, working: working) { stars, comment in
                    await perform("rating", body: RatingBody(stars: stars, comment: comment), done: "Thanks for rating")
                }
            }

            if let description = c.offer.description, !description.isEmpty {
                Text(description)
                    .foregroundStyle(theme.fgMuted)
            }
            if let brief = c.offer.brief, !brief.isEmpty {
                VStack(alignment: .leading, spacing: 8) {
                    Text("The brief").controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                    Text(brief).foregroundStyle(theme.fg)
                }
            }
            if let rewards = c.offer.rewards, !rewards.isEmpty {
                RewardsSection(rewards: rewards, brand: c.brand.name, title: c.isBrandSide ? "What the creator receives" : "What you receive")
            }
        }
        .padding(20)
        .padding(.bottom, 24)
    }

    // MARK: - Sections

    /// Who asks or comes (brands): photo, status, audience and platforms; opens the profile.
    private func creatorCard(_ c: Booking) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            NavigationLink(value: AppRoute.profile(c.creator.handle)) {
                HStack(spacing: 14) {
                    Avatar(name: c.creatorName, imageURL: c.otherImage, size: 64, elite: c.otherIsElite)
                    VStack(alignment: .leading, spacing: 4) {
                        HStack(spacing: 6) {
                            Text(c.creatorName).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg).lineLimit(1)
                            StatusTag(badge: c.creator.badge)
                        }
                        Text(StandingText.audience(c.creator.followers)).font(.subheadline).foregroundStyle(theme.fgMuted)
                        HStack(spacing: 10) {
                            ForEach((c.creator.platforms ?? []).filter(Platform.all.contains), id: \.self) { p in
                                Image("Platform-\(p)").resizable().scaledToFit().frame(width: 16, height: 16).foregroundStyle(theme.fgMuted)
                                    .accessibilityLabel(Platform.name(p))
                            }
                        }
                    }
                    Spacer(minLength: 8)
                    Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
                }
                .padding(16)
                .background(theme.surface, in: TokenShape(theme.radius.lg))
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
        }
    }

    private func facts(_ c: Booking) -> some View {
        VStack(spacing: 0) {
            part { fact("When", c.when) }
            if let location = c.location {
                Divider().overlay(theme.border)
                if let lat = location.lat, let lng = location.lng,
                   let url = URL(string: "https://maps.apple.com/?ll=\(lat),\(lng)&q=\(location.address.addingPercentEncoding(withAllowedCharacters: .urlQueryAllowed) ?? "")") {
                    Button { openURL(url) } label: {
                        part { fact("Where", location.address, link: true) }
                    }
                    .buttonStyle(.plain)
                    .accessibilityHint("Opens Maps")
                } else {
                    part { fact("Where", location.address) }
                }
            }
            Divider().overlay(theme.border)
            part { fact("Guests", c.partySize > 1 ? "Party of \(c.partySize)" : c.isBrandSide ? "No extra guests" : "Just you") }
            if let type = InvitationText.type(c.offer.collaborationType) {
                Divider().overlay(theme.border)
                part { fact("Type", type) }
            }
            part { contentFacts(c) }
        }
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }

    /// Who scanned the card, by when to answer or deliver, and what the brand may do with the content.
    @ViewBuilder
    private func contentFacts(_ c: Booking) -> some View {
        if let by = c.checkedInBy {
            Divider().overlay(theme.border)
            part { fact("Scanned by", by) }
        }
        if !c.isAttendance {
            Divider().overlay(theme.border)
            part { fact("Use of the content", BookingText.reuse(c.offer.contentReuse, brand: c.isBrandSide)) }
        }
        if c.isBrandSide, let by = c.answerBy {
            Divider().overlay(theme.border)
            part { fact("Answer by", BookingText.moment(by)) }
        }
        if let by = c.deliverBy {
            Divider().overlay(theme.border)
            part { fact("Content due", BookingText.day(by)) }
        } else if c.status == "confirmed", !c.isAttendance, let days = c.offer.deliverDays {
            Divider().overlay(theme.border)
            part { fact("Content due", "\(days) days after the visit") }
        }
    }

    private func fact(_ label: String, _ value: String, link: Bool = false) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 16) {
            Text(label).font(.subheadline).foregroundStyle(theme.fgMuted)
            Spacer(minLength: 8)
            Text(value)
                .displayFont(17, relativeTo: .body)
                .multilineTextAlignment(.trailing)
                .foregroundStyle(link ? theme.accent : theme.fg)
        }
        .padding(16)
        .contentShape(Rectangle())
    }

    /// The buttons, in the web's order. On the visit day: Show card (no PIN: the
    /// brand scans the card or types its number; user decision 2026-12-18).
    @ViewBuilder
    private func actions(_ c: Booking) -> some View {
        VStack(spacing: 12) {
            if c.showsCard {
                Button {
                    showsCard = true
                } label: {
                    Label("Show card", systemImage: "person.text.rectangle")
                }
                .buttonStyle(.primary)
            }
            if c.can("accept") {
                Button("Accept") { Task { await perform("accept", done: "Booking confirmed") } }
                    .buttonStyle(.primary)
            }
            if c.can("check_in") {
                NavigationLink(value: AppRoute.scan) { Label("Scan their card", systemImage: "qrcode.viewfinder") }
                    .buttonStyle(.primary)
            }
            if c.can("approve") {
                Button("Approve") { Task { await perform("approve", done: "Completed") } }
                    .buttonStyle(.primary)
            }
            if c.can("request_changes") {
                // A review is the creator's own opinion: only something agreed can be missing.
                Button(c.contentApproval == true ? "Request changes" : "Something is missing") { sendingBack = true }.buttonStyle(.secondary)
            }
            if c.can("decline") {
                Button("Decline") { Task { await perform("decline", done: "Declined") } }
                    .buttonStyle(.secondary)
            }
            if c.can("start_conversation") {
                Button {
                    // Straight into the chat (user decision 2026-12-23).
                    Task { if await perform("conversation") { openRoute(.thread(code)) } }
                } label: {
                    Label("Start conversation", systemImage: "bubble.left.and.bubble.right")
                }
                .buttonStyle(.secondary)
            }
            if c.can("deliver") {
                Button(c.delivery == nil ? "Submit delivery" : "Resubmit delivery") { delivering = true }
                    .buttonStyle(.primary)
            }
            if c.can("reschedule") {
                Button {
                    choosesDate = true
                } label: {
                    Label("Change date", systemImage: "calendar")
                }
                .buttonStyle(.secondary)
                // No other open date: dimmed and not tappable (user decision 2026-12-18).
                .disabled(c.rescheduleOptions.isEmpty)
                .opacity(c.rescheduleOptions.isEmpty ? 0.45 : 1)
                .accessibilityHint(c.rescheduleOptions.isEmpty ? "No other dates are open for this invitation." : "")
                .confirmationDialog("Propose another date", isPresented: $choosesDate, titleVisibility: .visible) {
                    ForEach(c.rescheduleOptions) { option in
                        Button(BookingText.slot(option.startsAt, anyTime: option.anyTime)) {
                            Task { await perform("reschedule", body: RescheduleBody(slotId: option.id), done: "New date proposed") }
                        }
                    }
                } message: {
                    Text("The other side accepts or declines. Until then your booking stays as it is.")
                }
            }
            if c.can("cancel") {
                let withdrawing = c.status == "requested" || c.status == "waitlisted"
                Button(role: .destructive) {
                    confirmsCancel = true
                } label: {
                    Label(withdrawing ? (c.isBrandSide ? "Withdraw invitation" : "Withdraw request") : "Cancel booking", systemImage: "xmark")
                }
                .buttonStyle(.secondary)
                .confirmationDialog(withdrawing ? (c.isBrandSide ? "Withdraw this invitation?" : "Withdraw this request?") : "Cancel this booking?", isPresented: $confirmsCancel, titleVisibility: .visible) {
                    Button(withdrawing ? "Yes, withdraw" : "Yes, cancel", role: .destructive) {
                        Task { await perform("cancel", done: withdrawing ? "Withdrawn" : "Booking cancelled") }
                    }
                    Button("Keep it", role: .cancel) {}
                } message: {
                    if c.cancelsLate == true {
                        Text(c.isBrandSide
                            ? "It is less than 24 hours until the visit, so this counts as a late cancellation."
                            : "It is less than 24 hours until the visit, so this counts as a late cancellation. 3 of them within a year count as a no-show.")
                    }
                }
            }
        }
        .disabled(working)
    }

    private func rescheduleCard(_ c: Booking, _ r: Booking.Reschedule) -> some View {
        let date = BookingText.slot(r.startsAt, anyTime: r.anyTime)
        return Card {
            VStack(alignment: .leading, spacing: 12) {
                Text(r.byMe ? "You proposed \(date). Waiting for an answer." : "\(c.otherName) proposed \(date).")
                    .font(.subheadline)
                    .foregroundStyle(theme.fg)
                if c.can("accept_reschedule") {
                    Button("Accept new date") { Task { await perform("reschedule/accept", done: "Booking moved") } }
                        .buttonStyle(.primary)
                }
                if c.can("decline_reschedule") || c.can("withdraw_reschedule") {
                    Button(c.can("withdraw_reschedule") ? "Withdraw" : "Keep current date") {
                        Task { await perform("reschedule/decline", done: "Date kept") }
                    }
                    .buttonStyle(.secondary)
                }
            }
        }
    }

    /// What the law asks of the creator, until the content is delivered (user decision 2026-12-25).
    private var adCard: some View {
        Card {
            HStack(alignment: .firstTextBaseline, spacing: 14) {
                Image(systemName: "megaphone").foregroundStyle(theme.accent).accessibilityHidden(true)
                VStack(alignment: .leading, spacing: 6) {
                    Text("This is advertising").displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg)
                    Text("You get something for this content, so by law it’s an ad. Write “Ad” or “Advertisement” at the very beginning, in the language of the post, and switch on the platform’s own label for paid partnerships.")
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }

    private func deliveryCard(_ c: Booking, _ d: Booking.Delivery) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            Text((c.changes?.open == true ? "Previous delivery" : "Delivery") + (d.rounds > 1 ? " · round \(d.rounds)" : ""))
                .controlLabel(size: 11)
                .foregroundStyle(theme.fgMuted)
            Card {
                VStack(alignment: .leading, spacing: 8) {
                    if let link = d.url, let url = URL(string: link) {
                        Link(destination: url) {
                            Label(link, systemImage: "link").lineLimit(2)
                        }
                        .foregroundStyle(theme.accent)
                    }
                    if let note = d.note, !note.isEmpty {
                        Text(note).font(.subheadline).foregroundStyle(theme.fg)
                    }
                    if c.isBrandSide, d.adLabelled == true {
                        HStack(spacing: 8) {
                            Image(systemName: "checkmark").foregroundStyle(theme.accent).accessibilityHidden(true)
                            Text("Marked as an ad, says \(c.creatorName).")
                        }
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                    }
                    if c.isBrandSide, c.status == "delivered" {
                        Text(c.contentApproval == true
                            ? "An advertisement needs your sign-off. Approve it, or send it back with what to change."
                            : "A review is the creator’s own opinion. It completes by itself after 3 days, unless something you agreed on is missing.")
                            .font(.footnote)
                            .foregroundStyle(theme.fgMuted)
                    }
                }
            }
        }
    }

    // MARK: - Loading and actions

    private func load() async {
        do {
            booking = try await BookingsAPI.show(code, session: session)
            failure = nil
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    @discardableResult
    private func perform(_ action: String, done: String? = nil) async -> Bool {
        await perform(action, body: Empty(), done: done)
    }

    /// Runs an action; the answer is the booking as it is now. True when it worked.
    @discardableResult
    private func perform(_ action: String, body: some Encodable & Sendable, done: String?) async -> Bool {
        working = true
        failure = nil
        notice = nil
        defer { working = false }
        do {
            booking = try await BookingsAPI.post(action, on: code, body: body, session: session)
            notice = done
            delivering = false
            sendingBack = false
            objecting = false
            return true
        } catch {
            session.handle(error)
            failure = error.localizedDescription
            return false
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

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    Text(missing
                        ? "Tell \(creator) what you agreed on is missing, for example a link. The opinion itself stays theirs."
                        : "Tell \(creator) what to change. The booking goes back to them to resubmit.")
                        .foregroundStyle(theme.fgMuted)
                    LongField(missing ? "What is missing?" : "What should change?", text: $note, limit: 1000)
                    Button("Send back") {
                        Task {
                            sending = true
                            await send(note.trimmingCharacters(in: .whitespacesAndNewlines))
                            sending = false
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(sending || note.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty)
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(missing ? "Something is missing" : "Request changes")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
    }
}

/// Submit (or resubmit) the delivery: a link to the post and/or a note, and
/// that it is marked as an ad.
struct DeliverySheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let booking: Booking
    let send: @MainActor (String?, String?) async -> Void

    @State private var url: String
    @State private var note: String
    @State private var isMarked: Bool
    @State private var sending = false

    init(booking: Booking, send: @escaping @MainActor (String?, String?) async -> Void) {
        self.booking = booking
        self.send = send
        _url = State(initialValue: booking.delivery?.url ?? "")
        _note = State(initialValue: booking.delivery?.note ?? "")
        _isMarked = State(initialValue: booking.delivery?.adLabelled ?? false)
    }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    FilledField("Link to your post") {
                        TextField("", text: $url)
                            .keyboardType(.URL)
                            .textContentType(.URL)
                            .textInputAutocapitalization(.never)
                            .autocorrectionDisabled()
                    }
                    FilledField("Note", multiline: true) {
                        TextField("", text: $note, axis: .vertical)
                            .lineLimit(3...8)
                            .padding(.vertical, 12)
                    }
                    Card {
                        Toggle(isOn: $isMarked) {
                            VStack(alignment: .leading, spacing: 2) {
                                Text("It’s marked as an ad").foregroundStyle(theme.fg)
                                Text("Clearly, at the very beginning.").font(.footnote).foregroundStyle(theme.fgMuted)
                            }
                        }
                        .tint(theme.action)
                    }
                    Button {
                        Task {
                            sending = true
                            await send(url.isEmpty ? nil : url, note.isEmpty ? nil : note)
                            sending = false
                        }
                    } label: {
                        if sending { ProgressView().tint(theme.actionFg) } else { Text("Send") }
                    }
                    .buttonStyle(.primary)
                    .disabled(sending || !isMarked || (url.isEmpty && note.isEmpty))
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(booking.delivery == nil ? "Submit delivery" : "Resubmit delivery")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button("Cancel") { dismiss() }
                }
            }
        }
        .presentationDetents([.medium, .large])
    }
}
