import DesignSystem
import SwiftUI

/// What a status brings, below the card's looks (the web's `StatusPerks`).
struct StatusPerks: View {
    @Environment(\.theme) private var theme
    let early: [MemberCardData.Early]

    private var lines: [String] {
        early.map { tr("\($0.label): new invitations \($0.hours) hours before everyone else") } + [
            tr("First on the waitlist when a place opens up"),
            tr("Shown first in the Club and in a brand’s requests"),
            tr("More looks for your card"),
        ]
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            SectionTitle(tr("What a status brings"))
            ForEach(lines, id: \.self) { line in
                HStack(alignment: .firstTextBaseline, spacing: 12) {
                    Image(systemName: "checkmark").font(.footnote.weight(.bold)).foregroundStyle(theme.accent).accessibilityHidden(true)
                    Text(line).font(.subheadline).foregroundStyle(theme.fg)
                }
            }
            Text(tr("And some invitations are kept for a status.")).font(.footnote).foregroundStyle(theme.fgMuted)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// Up to three others, where this one leads nowhere: declined, expired or full
/// (user decision 2026-12-25; the web's `Similar`).
struct Similar: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let code: String
    @State private var others: [Invitation] = []

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            if !others.isEmpty {
                SectionTitle(tr("You might also like"))
                TwoColumns(items: others, spacing: 16) { InvitationLink(invitation: $0) }
            }
        }
        .task { if others.isEmpty { others = (try? await InvitationsAPI.similar(code, session: session)) ?? [] } }
    }
}
