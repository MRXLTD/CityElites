import DesignSystem
import SwiftUI

/// One booking (the web's /bookings/CXXXX): when and where, the brand, and
/// what the creator can do next. The server decides the actions
/// (`available_actions`); this screen only shows them.
struct BookingScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let code: String
    @Binding var showsCard: Bool

    @State private var booking: Booking?
    @State private var failure: String?
    @State private var notice: String?
    @State private var working = false
    @State private var confirmsCancel = false
    @State private var choosesDate = false
    @State private var delivering = false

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
        .background(theme.bg)
        // The title is the page's own large heading; the bar keeps Back and the status.
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) {
                if let booking {
                    Pill(BookingText.status(booking.status), tone: BookingText.tone(booking.status))
                }
            }
            ToolbarItem(placement: .topBarTrailing) {
                NavigationLink(value: AppRoute.thread(code)) {
                    Image(systemName: "bubble.left.and.bubble.right")
                }
                .accessibilityLabel("Conversation")
            }
        }
        .task { await load() }
        .refreshable { await load() }
        .sheet(isPresented: $delivering) {
            if let booking {
                DeliverySheet(booking: booking) { url, note in
                    await perform("delivery", body: DeliveryBody(url: url, note: note), done: "Delivery sent")
                }
            }
        }
    }

    @ViewBuilder
    private func content(_ c: Booking) -> some View {
        VStack(alignment: .leading, spacing: 20) {
            Text(c.offer.title)
                .displayFont(32)
                .foregroundStyle(theme.fg)

            facts(c)
            brand(c)

            if let note = c.introNote, !note.isEmpty {
                Card { Text(note).font(.subheadline).foregroundStyle(theme.fg) }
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
                rescheduleCard(c, reschedule)
            }
            if let changes = c.changes, changes.open {
                Card {
                    VStack(alignment: .leading, spacing: 6) {
                        Text("\(c.brand.name) asked for changes")
                            .displayFont(18, relativeTo: .headline)
                            .foregroundStyle(theme.fg)
                        Text(changes.note).font(.subheadline).foregroundStyle(theme.fgMuted)
                    }
                }
            }
            if let delivery = c.delivery {
                deliveryCard(c, delivery)
            }

            actions(c)

            if c.can("rate") || c.rating.mine != nil {
                ratingCard(c)
            }
            if let events = c.events, !events.isEmpty {
                timeline(events)
            }
        }
        .padding(20)
        .padding(.bottom, 24)
    }

    // MARK: - Sections

    private func facts(_ c: Booking) -> some View {
        VStack(spacing: 0) {
            fact("When", c.when)
            if let location = c.location {
                Divider().overlay(theme.border)
                fact("Where", location.address)
            }
            Divider().overlay(theme.border)
            fact("Guests", "Party of \(c.partySize)")
        }
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }

    private func fact(_ label: String, _ value: String) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 16) {
            Text(label).foregroundStyle(theme.fgMuted)
            Spacer(minLength: 8)
            Text(value).multilineTextAlignment(.trailing).foregroundStyle(theme.fg)
        }
        .font(.subheadline)
        .padding(16)
    }

    private func brand(_ c: Booking) -> some View {
        NavigationLink(value: AppRoute.profile(c.brand.username)) {
            brandCard(c)
        }
        .buttonStyle(.plain)
    }

    private func brandCard(_ c: Booking) -> some View {
        Card {
            HStack(spacing: 14) {
                Avatar(name: c.brand.name, imageURL: c.brand.imageUrl.flatMap(URL.init(string:)), size: 56)
                VStack(alignment: .leading, spacing: 2) {
                    Text(c.brand.name)
                        .displayFont(20, relativeTo: .title3)
                        .foregroundStyle(theme.fg)
                    Text("@\(c.brand.username)")
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                }
                Spacer()
                Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
            }
        }
    }

    /// The buttons, in the web's order. On the visit day: Show card, and the PIN beside it.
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
                PinAction(code: c.code)
            }
            if c.can("accept") {
                Button("Accept") { Task { await perform("accept", done: "Booking confirmed") } }
                    .buttonStyle(.primary)
            }
            if c.can("decline") {
                Button("Decline") { Task { await perform("decline", done: "Declined") } }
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
                .confirmationDialog("Propose another date", isPresented: $choosesDate, titleVisibility: .visible) {
                    ForEach(c.rescheduleOptions) { option in
                        Button(BookingText.slot(option.startsAt, anyTime: option.anyTime)) {
                            Task { await perform("reschedule", body: RescheduleBody(slotId: option.id), done: "New date proposed") }
                        }
                    }
                } message: {
                    Text(c.rescheduleOptions.isEmpty
                        ? "No other dates are open for this invitation."
                        : "The other side accepts or declines. Until then your booking stays as it is.")
                }
            }
            if c.can("cancel") {
                let withdrawing = c.status == "requested" || c.status == "waitlisted"
                Button(role: .destructive) {
                    confirmsCancel = true
                } label: {
                    Label(withdrawing ? "Withdraw request" : "Cancel booking", systemImage: "xmark")
                }
                .buttonStyle(.secondary)
                .confirmationDialog(withdrawing ? "Withdraw this request?" : "Cancel this booking?", isPresented: $confirmsCancel, titleVisibility: .visible) {
                    Button(withdrawing ? "Yes, withdraw" : "Yes, cancel", role: .destructive) {
                        Task { await perform("cancel", done: withdrawing ? "Request withdrawn" : "Booking cancelled") }
                    }
                    Button("Keep it", role: .cancel) {}
                }
            }
        }
        .disabled(working)
    }

    private func rescheduleCard(_ c: Booking, _ r: Booking.Reschedule) -> some View {
        let date = BookingText.slot(r.startsAt, anyTime: r.anyTime)
        return Card {
            VStack(alignment: .leading, spacing: 12) {
                Text(r.byMe ? "You proposed \(date). Waiting for an answer." : "\(c.brand.name) proposed \(date).")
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
                }
            }
        }
    }

    private func ratingCard(_ c: Booking) -> some View {
        let r = c.rating
        let answer = { (yes: Bool) in yes ? "yes" : "no" }
        return Card {
            VStack(alignment: .leading, spacing: 12) {
                Text("How was it?")
                    .displayFont(20, relativeTo: .title3)
                    .foregroundStyle(theme.fg)
                if c.can("rate") {
                    Text("Would you recommend \(c.brand.name)?")
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                    HStack(spacing: 12) {
                        Button("Yes") { Task { await perform("rating", body: RatingBody(positive: true), done: "Thanks for rating") } }
                            .buttonStyle(.primary)
                        Button("No") { Task { await perform("rating", body: RatingBody(positive: false), done: "Thanks for rating") } }
                            .buttonStyle(.secondary)
                    }
                    .disabled(working)
                }
                if let mine = r.mine {
                    Text("You said \(answer(mine)).").font(.subheadline).foregroundStyle(theme.fg)
                }
                if r.revealed, let theirs = r.theirs {
                    Text("\(c.brand.name) said \(answer(theirs)).").font(.subheadline).foregroundStyle(theme.accent)
                } else if r.mine != nil {
                    Text("Thanks. Ratings stay hidden until both sides have rated.")
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                }
            }
        }
    }

    private func timeline(_ events: [Booking.Event]) -> some View {
        VStack(alignment: .leading, spacing: 14) {
            Text("Timeline")
                .displayFont(22, relativeTo: .title3)
                .foregroundStyle(theme.fg)
            ForEach(Array(events.enumerated()), id: \.offset) { _, event in
                HStack(alignment: .top, spacing: 12) {
                    Circle()
                        .fill(theme.accent)
                        .frame(width: 8, height: 8)
                        .padding(.top, 6)
                    VStack(alignment: .leading, spacing: 2) {
                        Text(BookingText.event(event.type))
                            .font(.subheadline)
                            .foregroundStyle(theme.fg)
                        Text(BookingText.moment(event.at))
                            .font(.footnote)
                            .foregroundStyle(theme.fgMuted)
                        if let note = event.note, !note.isEmpty {
                            Text(note).font(.footnote).foregroundStyle(theme.fgMuted)
                        }
                    }
                }
            }
        }
        .padding(.top, 8)
    }

    // MARK: - Loading and actions

    private func load() async {
        do {
            booking = try await BookingsAPI.show(code, session: session)
            failure = nil
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    private func perform(_ action: String, done: String) async {
        await perform(action, body: Empty(), done: done)
    }

    /// Runs an action; the answer is the booking as it is now.
    private func perform(_ action: String, body: some Encodable & Sendable, done: String) async {
        working = true
        failure = nil
        notice = nil
        defer { working = false }
        do {
            booking = try await BookingsAPI.post(action, on: code, body: body, session: session)
            notice = done
            delivering = false
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

/// Submit (or resubmit) the delivery: a link to the post and/or a note.
struct DeliverySheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let booking: Booking
    let send: @MainActor (String?, String?) async -> Void

    @State private var url: String
    @State private var note: String
    @State private var sending = false

    init(booking: Booking, send: @escaping @MainActor (String?, String?) async -> Void) {
        self.booking = booking
        self.send = send
        _url = State(initialValue: booking.delivery?.url ?? "")
        _note = State(initialValue: booking.delivery?.note ?? "")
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
                    .disabled(sending || (url.isEmpty && note.isEmpty))
                }
                .padding(20)
            }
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
