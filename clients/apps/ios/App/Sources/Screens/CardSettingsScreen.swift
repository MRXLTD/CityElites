import DesignSystem
import SwiftUI

/// Card Settings (the web's /me/card): the card's finish and shimmer, with a
/// live preview, saved to the account so the web shows the same card.
struct CardSettingsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool

    @State private var card: MemberCardData?
    @State private var finish = "lime"
    @State private var shimmer = "sheen"
    @State private var failure: String?

    private static let shimmers = [("sheen", "Sheen"), ("holo", "Holo"), ("glitter", "Glitter"), ("matte", "Matte")]
    private let columns = Array(repeating: GridItem(.flexible(), spacing: 12), count: 4)

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 28) {
                preview

                VStack(alignment: .leading, spacing: 12) {
                    label("Finish")
                    LazyVGrid(columns: columns, spacing: 16) {
                        ForEach(Tokens.cardFinishes, id: \.name) { item in
                            swatch(item)
                        }
                    }
                }

                VStack(alignment: .leading, spacing: 12) {
                    label("Shimmer")
                    Picker("Shimmer", selection: $shimmer) {
                        ForEach(Self.shimmers, id: \.0) { Text($0.1).tag($0.0) }
                    }
                    .pickerStyle(.segmented)
                    Text("The light follows your phone as you tilt it.")
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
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
        .navigationTitle("Card Settings")
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .onChange(of: finish) { old, _ in Task { await save(revert: { finish = old }) } }
        .onChange(of: shimmer) { old, _ in Task { await save(revert: { shimmer = old }) } }
        .sensoryFeedback(.selection, trigger: finish)
        .sensoryFeedback(.selection, trigger: shimmer)
    }

    private var preview: some View {
        let c = card ?? Sample.card
        return MemberCard(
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

    private func swatch(_ item: CardFinishTokens) -> some View {
        let on = item.name == finish
        return Button {
            finish = item.name
        } label: {
            VStack(spacing: 8) {
                TokenShape(10)
                    .fill(item.background.gradient)
                    .aspectRatio(MemberCard.ratio, contentMode: .fit)
                    .overlay { TokenShape(10).strokeBorder(on ? theme.fg : theme.border, lineWidth: on ? 2 : 1) }
                    .overlay {
                        if on {
                            Image(systemName: "checkmark").font(.footnote.bold()).foregroundStyle(item.ink.color)
                        }
                    }
                Text(item.label)
                    .font(.caption)
                    .foregroundStyle(on ? theme.fg : theme.fgMuted)
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
            }
        }
        .buttonStyle(.plain)
        .accessibilityLabel(item.label)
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
                       tier: tier, badge: badge, completed: completed, finish: finish, shimmer: shimmer, url: url)
    }
}
