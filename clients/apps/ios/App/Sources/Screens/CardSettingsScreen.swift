import DesignSystem
import SwiftUI

/// Card Settings (the web's /me/card): the card's finish and shimmer, with a
/// live preview, saved to the account so the web shows the same card.
/// The finishes sit on one strip under the statuses that unlock them; shimmers
/// unlock one per status, so a Member (Matte only) has no choice.
struct CardSettingsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool

    @State private var card: MemberCardData?
    @State private var finish = "standard"
    @State private var shimmer = "matte"
    @State private var failure: String?

    private static var shimmerNames: [String: String] { ["matte": tr("Matte"), "sheen": tr("Sheen"), "holo": tr("Holo"), "glitter": tr("Glitter")] }

    private var status: String { card?.tier ?? "member" }
    private var rank: Int { Tokens.cardStatuses.firstIndex(of: status) ?? 0 }
    private var nextStatus: String? { rank + 1 < Tokens.cardStatuses.count ? Tokens.cardStatuses[rank + 1] : nil }
    private var openShimmers: [String] { Array(Tokens.cardShimmers.prefix(rank + 1)) }
    private func name(_ status: String) -> String { StandingText.statuses[status] ?? status }
    /// The statuses over the finishes: which is theirs, and which are still to reach.
    private var groups: [CardFinishPicker.Group] {
        Tokens.cardStatuses.enumerated().map { index, s in
            .init(status: s, title: name(s), note: index == rank ? tr("Your status") : index > rank ? tr("Reach \(name(s))") : "", open: index <= rank)
        }
    }

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 28) {
                part { preview }

                VStack(alignment: .leading, spacing: 8) {
                    CardFinishPicker(tr("Finish"), selection: $finish, groups: groups)
                        // The strip runs from edge to edge.
                        .padding(.horizontal, -20)
                    if status == "member", let next = nextStatus {
                        let finishes = Tokens.cardFinishes.filter { $0.status == next }.map { tr(name: $0.label) }
                        Text(tr("Reach \(name(next)) to unlock \(finishes.formatted(.list(type: .and))) and the \(Self.shimmerNames[Tokens.cardShimmers[rank + 1]] ?? "") shimmer."))
                            .font(.footnote)
                            .foregroundStyle(theme.fgMuted)
                    }
                }

                if status != "member" {
                    VStack(alignment: .leading, spacing: 12) {
                        part { label(tr("Shimmer")) }
                        // Every shimmer is shown; those above the status are dimmed and cannot be picked.
                        SegmentedPicker(selection: $shimmer, options: Tokens.cardShimmers.map {
                            .init($0, Self.shimmerNames[$0] ?? $0, enabled: openShimmers.contains($0))
                        })
                        .accessibilityLabel(tr("Shimmer"))
                        Group {
                            if let next = nextStatus {
                                Text(tr("The light follows your phone as you tilt it. \(Self.shimmerNames[Tokens.cardShimmers[rank + 1]] ?? "") unlocks at \(name(next))."))
                            } else {
                                Text(tr("The light follows your phone as you tilt it."))
                            }
                        }
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
                    }
                }

                Button {
                    showsCard = true
                } label: {
                    Label(tr("Open My Card"), systemImage: "person.text.rectangle")
                }
                .buttonStyle(.primary)

                if let failure { FormMessage(failure) }
                if let early = card?.earlyAccess { StatusPerks(early: early) }
            }
            .padding(20)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("Card settings"))
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .onChange(of: finish) { old, _ in Task { await save(revert: { finish = old }) } }
        .onChange(of: shimmer) { old, _ in Task { await save(revert: { shimmer = old }) } }
        .sensoryFeedback(.selection, trigger: finish)
        .sensoryFeedback(.selection, trigger: shimmer)
    }

    @ViewBuilder
    private var preview: some View {
        if let c = card {
            part { cardPreview(c) }
        } else {
            // A blank card until the member's own arrives, never someone else's (user decision 2026-12-19).
            TokenShape(theme.radius.member)
                .fill(theme.surface)
                .aspectRatio(1.586, contentMode: .fit)
                .frame(maxWidth: 420)
                .frame(maxWidth: .infinity)
                .accessibilityHidden(true)
        }
    }

    private func cardPreview(_ c: MemberCardData) -> some View {
        MemberCard(
            house: AppConfig.displayName,
            name: c.name,
            handle: c.handle,
            tier: c.tierLabel,
            facts: [.init(tr("Card number"), c.numberInBlocks), .init(tr("Member since"), c.memberSinceLabel)],
            code: c.url,
            finish: finish,
            shimmer: shimmer,
            landscape: true,
            elite: c.isElite
        )
        .id(finish + shimmer)
        .frame(maxWidth: 420)
        .frame(maxWidth: .infinity)
    }

    private func label(_ text: String) -> some View {
        Text(text).controlLabel().foregroundStyle(theme.fgMuted)
    }

    private func load() async {
        do {
            if let api = session.api, session.me != nil {
                let loaded: MemberCardData = try await api.get("me/card")
                card = loaded
                finish = loaded.finish
                shimmer = loaded.shimmer
            } else {
                card = Sample.card
                finish = Sample.card.finish
                shimmer = Sample.card.shimmer
            }
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    /// Saves both choices; on failure the picker goes back.
    private func save(revert: @escaping () -> Void) async {
        guard let api = session.api, let card, finish != card.finish || shimmer != card.shimmer else { return }
        do {
            let me: Me = try await api.patch("me/preferences", PreferencesPatch(cardFinish: finish, cardShimmer: shimmer))
            self.card = card.with(finish: me.cardFinish, shimmer: me.cardShimmer)
            // Home's card follows at once.
            session.update(me)
            failure = nil
        } catch {
            session.handle(error)
            failure = error.localizedDescription
            revert()
        }
    }
}

extension MemberCardData {
    func with(finish: String, shimmer: String) -> MemberCardData {
        MemberCardData(code: code, number: number, name: name, handle: handle, imageUrl: imageUrl, memberSince: memberSince,
                       tier: tier, tierLabel: tierLabel, badge: badge, completed: completed, finish: finish, shimmer: shimmer,
                       unlocked: unlocked, url: url, earlyAccess: earlyAccess)
    }
}
