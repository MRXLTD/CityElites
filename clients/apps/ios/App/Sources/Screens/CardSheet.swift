import DesignSystem
import SwiftUI

/// Every finish in one shimmer on one page, for pictures only
/// (`-screenshot.door cards -screenshot.shimmer holo`): each card drawn at its
/// own size, then made smaller.
struct CardSheet: View {
    let shimmer: String
    private let columns = Array(repeating: GridItem(.fixed(122), spacing: 8), count: 3)

    var body: some View {
        LazyVGrid(columns: columns, spacing: 8) {
            ForEach(Tokens.cardFinishes) { finish in
                card(finish)
                    .frame(width: 340)
                    .scaleEffect(0.36)
                    .frame(width: 122, height: 194)
            }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Color.black)
    }

    private func card(_ finish: CardFinishTokens) -> some View {
        let sample = Sample.card
        return MemberCard(
            house: AppConfig.displayName, name: sample.name, handle: sample.handle, tier: tr(name: finish.label),
            facts: [.init(tr("Card number"), sample.numberInBlocks), .init(tr("Member since"), sample.memberSinceLabel)],
            code: sample.url, finish: finish.name, shimmer: shimmer
        )
    }
}
