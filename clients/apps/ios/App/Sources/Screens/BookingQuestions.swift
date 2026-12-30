import DesignSystem
import SwiftUI

/// What a booking asks apart from its usual buttons: whether the visit took
/// place, an objection, content that is late, changed terms (user decisions
/// 2026-12-25; the web's `BookingQuestions`).
struct BookingQuestions: View {
    @Environment(\.theme) private var theme
    let booking: Booking
    let working: Bool
    /// The call, its body, and what to say when it worked.
    let answer: @MainActor (String, AnswerBody, String?) async -> Void
    let object: () -> Void

    private var name: String { booking.otherName }

    var body: some View {
        VStack(alignment: .leading, spacing: 16) {
            if booking.can("arrived") { arrival }
            if booking.can("object") {
                AskCard("\(name) says you didn’t come", "If that is wrong, tell us within 7 days. Our team looks into it and decides.") {
                    Button("I was there", action: object).buttonStyle(.primary)
                }
            }
            if booking.status == "disputed" { reviewing }
            if booking.can("close_undelivered") { overdue }
            if booking.deliveryOverdue == true, !booking.isBrandSide {
                FormMessage("Your content is overdue. \(name) may give you more time or close the booking.")
            }
            if booking.termsWaiting == true {
                Notice("You changed the terms. \(name) hasn’t answered yet and keeps the old ones until then.", tone: .warning)
            }
            if booking.can("accept_terms"), let change = booking.termsChange { terms(change) }
        }
        .disabled(working)
    }

    /// Did it take place? With a brand that has no place of its own the creator starts it,
    /// and the brand may confirm that or say it did not happen.
    private var arrival: some View {
        let brand: Bool = booking.isBrandSide
        let remote: Bool = booking.isRemote
        let started: Bool = remote && booking.status == "checked_in"
        let title: String = started ? "\(name) has started" : remote ? "Did your collaboration with \(name) take place?" : brand ? "Did \(name) come?" : "Did you visit \(name)?"
        let text: String = started ? "You can confirm it, or tell us if it didn’t happen." : remote ? "Nobody started it on the day." : "Nobody scanned the card on the day."
        let yes: String = started ? "Confirm" : remote ? "Yes, it did" : brand ? "Yes, they came" : "Yes, I was there"
        let no: String = remote ? "It didn’t happen" : brand ? "No, they didn’t" : "No, I wasn’t"
        return AskCard(title, text) {
            Button(yes) { send("arrival", AnswerBody(came: true), "Visit recorded") }.buttonStyle(.primary)
            Button(no) { send("arrival", AnswerBody(came: false), nil) }.buttonStyle(.secondary)
        }
    }

    private var reviewing: some View {
        AskCard("Our team is looking into this", "The creator says they were there. You both hear from us.") {
            if let words = booking.objection {
                Text("“\(words)”").font(.subheadline).foregroundStyle(theme.fgMuted)
            }
        }
    }

    private var overdue: some View {
        AskCard("\(name) hasn’t delivered", "The time for the content is over. Give more time, or close the booking as not delivered.") {
            HStack(spacing: 8) {
                ForEach([3, 7, 14], id: \.self) { days in
                    Button("\(days) days") { send("delivery/extend", AnswerBody(days: days), "More time given") }
                        .buttonStyle(.secondaryCompact)
                        .accessibilityLabel("\(days) more days")
                }
            }
            Button("Close as not delivered") { send("delivery/close", AnswerBody(), nil) }.buttonStyle(.secondary)
        }
    }

    private func terms(_ change: Booking.TermsChange) -> some View {
        AskCard("\(name) changed the terms", "Your booking keeps what you agreed on until you accept.") {
            if let place = change.location { changed("New address", place.address) }
            if change.changed.contains("brief") { changed("What to show", change.brief) }
            if change.changed.contains("rewards") { RewardsSection(rewards: change.rewards, brand: booking.brand.name) }
            if change.changed.contains("content") { changed("You create", change.contentSummary ?? "Nothing") }
            if change.changed.contains("languages") { changed("Languages", InvitationText.languages((change.languages ?? []).map(\.name)) ?? "Any language") }
            if change.changed.contains("deliver_days") { changed("Content due", InvitationText.deadline(change.deliverDays)) }
            if change.changed.contains("guests_allowed") { changed("Guests", "\(change.guestsAllowed)") }
            Button("Accept new terms") { send("terms", AnswerBody(accept: true), "New terms accepted") }.buttonStyle(.primary)
            Button("Keep what we agreed") { send("terms", AnswerBody(accept: false), "The agreed terms stay") }.buttonStyle(.secondary)
        }
    }

    private func changed(_ label: String, _ text: String) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(label).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            Text(text).font(.subheadline).foregroundStyle(theme.fg)
        }
    }

    private func send(_ action: String, _ body: AnswerBody, _ done: String?) {
        Task { await answer(action, body, done) }
    }
}

/// Blind mutual rating: stars and, if they like, a comment (user decision 2026-12-25).
struct RatingCard: View {
    @Environment(\.theme) private var theme
    let booking: Booking
    let working: Bool
    let send: @MainActor (Int, String?) async -> Void
    @State private var stars = 0
    @State private var comment = ""

    private var name: String { booking.otherName }
    private var closes: String? { booking.rating.closesAt.map { BookingText.day($0) } }

    var body: some View {
        Card {
            VStack(alignment: .leading, spacing: 14) {
                Text(booking.can("rate") ? "Rate your collaboration" : "Your ratings").displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
                if booking.can("rate") { form } else { given }
            }
        }
    }

    @ViewBuilder
    private var form: some View {
        let until = closes.map { " Possible until \($0)." } ?? ""
        Text("How was it with \(name)?\(until)").font(.subheadline).foregroundStyle(theme.fgMuted)
        StarPicker("Your rating", value: $stars)
        if stars > 0 {
            LongField("Comment (optional)", text: $comment, limit: 1000)
            Text("Only \(name) and our team can read it.").font(.footnote).foregroundStyle(theme.fgMuted)
        }
        Button("Send rating") {
            let words = comment.trimmingCharacters(in: .whitespacesAndNewlines)
            Task { await send(stars, words.isEmpty ? nil : words) }
        }
        .buttonStyle(.primary)
        .disabled(stars == 0 || working)
    }

    @ViewBuilder
    private var given: some View {
        let r = booking.rating
        if let mine = r.myStars { rating("Your rating", mine, r.myComment) }
        if let theirs = r.theirStars {
            rating("From \(name)", theirs, r.theirComment)
        } else {
            Text(waiting(r)).font(.subheadline).foregroundStyle(theme.fgMuted)
        }
    }

    private func waiting(_ r: Booking.Rating) -> String {
        if r.revealed { return "\(name) didn’t rate." }
        let after = closes.map { ", or after \($0)" } ?? ""
        return "Thanks. \(name) sees it once both of you have rated\(after)."
    }

    private func rating(_ label: String, _ stars: Int, _ comment: String?) -> some View {
        VStack(alignment: .leading, spacing: 6) {
            Text(label).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            StarRow(stars)
            if let comment, !comment.isEmpty { Text(comment).font(.subheadline).foregroundStyle(theme.fg) }
        }
    }
}

/// "I was there": what the creator tells our team.
struct ObjectionSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let brand: String
    let send: @MainActor (String) async -> Void
    @State private var note = ""
    @State private var sending = false

    private var words: String { note.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    Text("Tell us what happened at \(brand). Our team looks into it, and you both hear from us.").foregroundStyle(theme.fgMuted)
                    LongField("What happened?", text: $note, limit: 1000)
                    Button("Send to our team") {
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
            .navigationTitle("I was there")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
    }
}
