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
                QuestionCard("\(name) says you didn’t come", "If that is wrong, tell us within 7 days. Our team looks into it and decides.") {
                    Button("I was there", action: object).buttonStyle(.primary)
                }
            }
            if booking.status == "disputed" { reviewing }
            if booking.can("close_undelivered") { overdue }
            if booking.deliveryOverdue == true, !booking.isBrandSide {
                FormMessage("Your content is overdue. \(name) may give you more time or close the booking.")
            }
            if booking.termsWaiting == true {
                Text("You changed the terms. \(name) hasn’t answered yet and keeps the old ones until then.")
                    .font(.subheadline)
                    .foregroundStyle(theme.noticeInk)
            }
            if booking.can("accept_terms"), let change = booking.termsChange { terms(change) }
        }
        .disabled(working)
    }

    private var arrival: some View {
        let brand = booking.isBrandSide
        return QuestionCard(brand ? "Did \(name) come?" : "Did you visit \(name)?", "Nobody scanned the card on the day.") {
            Button(brand ? "Yes, they came" : "Yes, I was there") { send("arrival", AnswerBody(came: true), "Visit recorded") }.buttonStyle(.primary)
            Button(brand ? "No, they didn’t" : "No, I wasn’t") { send("arrival", AnswerBody(came: false), nil) }.buttonStyle(.secondary)
        }
    }

    private var reviewing: some View {
        QuestionCard("Our team is looking into this", "The creator says they were there. You both hear from us.") {
            if let words = booking.objection {
                Text("“\(words)”").font(.subheadline).foregroundStyle(theme.fgMuted)
            }
        }
    }

    private var overdue: some View {
        QuestionCard("\(name) hasn’t delivered", "The time for the content is over. Give more time, or close the booking as not delivered.") {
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
        QuestionCard("\(name) changed the terms", "Your booking keeps what you agreed on until you accept.") {
            if change.changed.contains("brief") { changed("The brief", change.brief) }
            if change.changed.contains("rewards") { RewardsSection(rewards: change.rewards, brand: booking.brand.name) }
            if change.changed.contains("guests_allowed") { changed("Guests", "\(change.guestsAllowed)") }
            if change.changed.contains("content_reuse") { changed("Use of the content", BookingText.reuse(change.contentReuse, brand: false)) }
            if change.changed.contains("extra"), let extra = change.extra { ExtraCard(extra: extra) }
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

/// A question with its answers, set apart by an accent edge.
private struct QuestionCard<Content: View>: View {
    @Environment(\.theme) private var theme
    private let title: String
    private let text: String
    private let content: Content

    init(_ title: String, _ text: String, @ViewBuilder content: () -> Content) {
        self.title = title
        self.text = text
        self.content = content()
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(title).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
            Text(text).font(.subheadline).foregroundStyle(theme.fgMuted)
            content
        }
        .padding(16)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.action, lineWidth: 1) }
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
                Text("How was it?").displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
                if booking.can("rate") { form } else { given }
            }
        }
    }

    @ViewBuilder
    private var form: some View {
        let until = closes.map { " Possible until \($0)." } ?? ""
        Text("Rate your collaboration with \(name).\(until)").font(.subheadline).foregroundStyle(theme.fgMuted)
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
