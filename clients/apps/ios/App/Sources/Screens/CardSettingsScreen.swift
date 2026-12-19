import DesignSystem
import SwiftUI

/// Card Settings (the web's /me/card): the card's finish and shimmer, with a
/// live preview, saved to the account so the web shows the same card.
/// Finishes are grouped by the status that unlocks them (locked ones dimmed);
/// shimmers unlock one per status, so a Member (Matte only) has no choice.
struct CardSettingsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool

    @State private var card: MemberCardData?
    @State private var finish = "standard"
    @State private var shimmer = "matte"
    @State private var failure: String?

    private static let shimmerNames = ["matte": "Matte", "sheen": "Sheen", "holo": "Holo", "glitter": "Glitter"]
    private let columns = Array(repeating: GridItem(.flexible(), spacing: 12), count: 4)

    private var status: String { card?.tier ?? "member" }
    private var rank: Int { Tokens.cardStatuses.firstIndex(of: status) ?? 0 }
    private var nextStatus: String? { rank + 1 < Tokens.cardStatuses.count ? Tokens.cardStatuses[rank + 1] : nil }
    private var openShimmers: [String] { Array(Tokens.cardShimmers.prefix(rank + 1)) }
    private func name(_ status: String) -> String { StandingText.statuses[status] ?? status }
    private func isOpen(_ s: String) -> Bool { (Tokens.cardStatuses.firstIndex(of: s) ?? 0) <= rank }

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 28) {
                preview

                VStack(alignment: .leading, spacing: 4) {
                    label("Finish")
                    ForEach(Tokens.cardStatuses, id: \.self) { group in
                        finishGroup(group)
                    }
                    if status == "member", let next = nextStatus {
                        let finishes = Tokens.cardFinishes.filter { $0.status == next }.map(\.label)
                        Text("Reach \(name(next)) to unlock \(finishes.formatted(.list(type: .and))) and the \(Self.shimmerNames[Tokens.cardShimmers[rank + 1]] ?? "") shimmer.")
                            .font(.footnote)
                            .foregroundStyle(theme.fgMuted)
                            .padding(.top, 8)
                    }
                }

                if status != "member" {
                    VStack(alignment: .leading, spacing: 12) {
                        label("Shimmer")
                        // Every shimmer is shown; those above the status are dimmed and cannot be picked.
                        SegmentedPicker(selection: $shimmer, options: Tokens.cardShimmers.map {
                            .init($0, Self.shimmerNames[$0] ?? $0, enabled: openShimmers.contains($0))
                        })
                        .accessibilityLabel("Shimmer")
                        Group {
                            if let next = nextStatus {
                                Text("The light follows your phone as you tilt it. \(Self.shimmerNames[Tokens.cardShimmers[rank + 1]] ?? "") unlocks at \(name(next)).")
                            } else {
                                Text("The light follows your phone as you tilt it.")
                            }
                        }
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
                    }
                }

                Button {
                    showsCard = true
                } label: {
                    Label("Open My Card", systemImage: "person.text.rectangle")
                }
                .buttonStyle(.primary)

                if let failure { FormMessage(failure) }
            }
            .padding(20)
        }
        .background(theme.bg)
        .navigationTitle("Card settings")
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
            cardPreview(c)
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
            facts: [.init("Card number", c.numberInBlocks), .init("Member since", c.memberSinceLabel)],
            code: c.url,
            finish: finish,
            shimmer: shimmer,
            landscape: true
        )
        .id(finish + shimmer)
        .frame(maxWidth: 420)
        .frame(maxWidth: .infinity)
    }

    /// One status's finishes: its name, whether it is theirs, or still to reach (nothing for one already passed).
    private func finishGroup(_ group: String) -> some View {
        let open = isOpen(group)
        let note = group == status ? "Your status" : open ? "" : "Reach \(name(group))"
        return VStack(alignment: .leading, spacing: 12) {
            Divider().overlay(theme.border).opacity(group == Tokens.cardStatuses.first ? 0 : 1)
            HStack(alignment: .firstTextBaseline) {
                Text(name(group))
                    .displayFont(17, relativeTo: .headline)
                    .foregroundStyle(group == "city_elite" ? theme.accent : theme.fg)
                    .accessibilityAddTraits(.isHeader)
                Spacer()
                Text(note)
                    .font(.caption)
                    .foregroundStyle(group == status ? theme.accent : theme.fgMuted)
            }
            LazyVGrid(columns: columns, spacing: 16) {
                ForEach(Tokens.cardFinishes.filter { $0.status == group }, id: \.name) { item in
                    swatch(item, open: open, note: note)
                }
            }
        }
        .padding(.top, 8)
    }

    private func swatch(_ item: CardFinishTokens, open: Bool, note: String) -> some View {
        let on = item.name == finish
        return Button {
            finish = item.name
        } label: {
            VStack(spacing: 8) {
                TokenShape(10)
                    .fill(item.background.gradient)
                    .overlay { CardFinishGlow(item).clipShape(TokenShape(10)) }
                    .aspectRatio(MemberCard.ratio, contentMode: .fit)
                    .overlay { TokenShape(10).strokeBorder(on ? theme.fg : theme.border, lineWidth: on ? 2 : 1) }
                    .overlay {
                        if on {
                            Image(systemName: "checkmark").font(.footnote.bold()).foregroundStyle(item.ink.color)
                        }
                    }
                    .opacity(open ? 1 : 0.35)
                Text(item.label)
                    .font(.caption)
                    .foregroundStyle(on ? theme.fg : open ? theme.fgMuted : theme.fgSubtle)
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
            }
        }
        .buttonStyle(.plain)
        .disabled(!open)
        .accessibilityLabel(open ? item.label : "\(item.label), \(note)")
        .accessibilityAddTraits(on ? .isSelected : [])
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
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    /// Saves both choices; on failure the picker goes back.
    private func save(revert: @escaping () -> Void) async {
        guard let api = session.api, let card, finish != card.finish || shimmer != card.shimmer else { return }
        do {
            _ = try await api.patch("me/preferences", PreferencesPatch(cardFinish: finish, cardShimmer: shimmer), as: Empty.self)
            self.card = card.with(finish: finish, shimmer: shimmer)
            failure = nil
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
            revert()
        }
    }
}

extension MemberCardData {
    func with(finish: String, shimmer: String) -> MemberCardData {
        MemberCardData(code: code, number: number, name: name, handle: handle, imageUrl: imageUrl, memberSince: memberSince,
                       tier: tier, tierLabel: tierLabel, badge: badge, completed: completed, finish: finish, shimmer: shimmer,
                       unlocked: unlocked, url: url)
    }
}
