import DesignSystem
import SwiftUI

/// On top of the rewards, for a status and above. Everyone reads it: it shows
/// what a status is worth (user decision 2026-12-25; the web's `ExtraCard`).
struct ExtraCard: View {
    @Environment(\.theme) private var theme
    let extra: Invitation.Extra

    var body: some View {
        HStack(alignment: .top, spacing: 14) {
            Image(systemName: "plus")
                .font(.headline)
                .foregroundStyle(theme.accent)
                .frame(width: 40, height: 40)
                .background(theme.surfaceRaised, in: Circle())
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 5) {
                Text("On top for \(extra.label)").displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg)
                if let guests = extra.guestsLine { Text(guests).font(.subheadline).foregroundStyle(theme.fgMuted) }
                if let details = extra.details, !details.isEmpty { Text(details).font(.subheadline).foregroundStyle(theme.fgMuted) }
                if extra.yours == true { Text("This includes you.").font(.subheadline).foregroundStyle(theme.accent) }
            }
            Spacer(minLength: 0)
        }
        .padding(16)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(extra.yours == false ? theme.border : theme.accent, lineWidth: 1) }
        .accessibilityElement(children: .combine)
    }
}

/// What a status brings, below the card's looks (the web's `StatusPerks`).
struct StatusPerks: View {
    @Environment(\.theme) private var theme
    let early: [MemberCardData.Early]

    private var lines: [String] {
        early.map { "\($0.label): new invitations \($0.hours) hours before everyone else" } + [
            "First on the waitlist when a place opens up",
            "Shown first in the Club and in a brand’s requests",
            "More looks for your card",
        ]
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            SectionTitle("What a status brings")
            ForEach(lines, id: \.self) { line in
                HStack(alignment: .firstTextBaseline, spacing: 12) {
                    Image(systemName: "checkmark").font(.footnote.weight(.bold)).foregroundStyle(theme.accent).accessibilityHidden(true)
                    Text(line).font(.subheadline).foregroundStyle(theme.fg)
                }
            }
            Text("And what a brand adds itself: something on top, or places kept for a status.")
                .font(.footnote)
                .foregroundStyle(theme.fgMuted)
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
                SectionTitle("You might also like")
                LazyVGrid(columns: ProfileScreen.grid, alignment: .leading, spacing: 22) {
                    ForEach(others) { other in
                        NavigationLink(value: AppRoute.invitation(other.code)) { InvitationCard(invitation: other, compact: true) }
                            .buttonStyle(.plain)
                    }
                }
            }
        }
        .task { if others.isEmpty { others = (try? await InvitationsAPI.similar(code, session: session)) ?? [] } }
    }
}
