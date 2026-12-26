import DesignSystem
import SwiftUI

// A brand's perks by status in its forms (user decisions 2026-12-25; the web's `Perks`).

/// Everyone, or from a status up.
struct StatusPills: View {
    let statuses: [HouseOptions.Status]
    let everyone: String
    @Binding var status: String?

    init(_ everyone: String, statuses: [HouseOptions.Status], status: Binding<String?>) {
        self.everyone = everyone
        self.statuses = statuses
        _status = status
    }

    var body: some View {
        FlowLayout(spacing: 8) {
            ChoicePill(everyone, on: status == nil) { status = nil }
            ForEach(statuses) { one in
                ChoicePill(one.label, on: status == one.status) { status = one.status }
            }
        }
    }
}

struct ExtraDraft: Equatable, Sendable {
    var status: String?
    var guests = 0
    var details = ""

    init(_ extra: Invitation.Extra? = nil) {
        guard let extra else { return }
        status = extra.status
        guests = extra.guests
        details = extra.details ?? ""
    }

    /// Nothing filled in is nothing on top.
    var body: ExtraBody? {
        let words = details.trimmingCharacters(in: .whitespacesAndNewlines)
        guard let status, guests > 0 || !words.isEmpty else { return nil }
        return ExtraBody(status: status, guests: guests, details: words.isEmpty ? nil : words)
    }
}

/// Who may ask, and what the brand adds from a status up.
struct PerksFields: View {
    @Environment(\.theme) private var theme
    let statuses: [HouseOptions.Status]
    @Binding var minStatus: String?
    @Binding var extra: ExtraDraft

    var body: some View {
        FormGroup("Who can request", hint: "Lower statuses still see the invitation, and what they need for it.") {
            StatusPills("Every status", statuses: statuses, status: $minStatus)
        }
        FormGroup("On top for higher statuses", hint: "More guests, something more or both. Everyone sees what a higher status brings.") {
            StatusPills("Nothing on top", statuses: statuses, status: $extra.status)
            if extra.status != nil {
                Card {
                    Stepper("More guests: \(extra.guests)", value: $extra.guests, in: 0 ... 5)
                        .font(.subheadline)
                        .foregroundStyle(theme.fg)
                }
                LongField("Something more", hint: "For example a welcome drink or a better room.", text: $extra.details, limit: 300)
            }
        }
    }
}
