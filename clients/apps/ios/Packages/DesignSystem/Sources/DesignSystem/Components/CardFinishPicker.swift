import SwiftUI

/// The member card's finishes on one strip that scrolls sideways, under the
/// statuses that unlock them (Card settings; user decision 2026-12-24). A
/// status brings its finishes to the front, and scrolling lights the status of
/// the finishes in front. Those above the member's own status are greyed out
/// and cannot be picked, never behind a lock.
public struct CardFinishPicker: View {
    /// One status over the strip.
    public struct Group: Identifiable {
        public let id: String
        let title: String
        let note: String
        let open: Bool

        /// `status` as in the tokens; `note` is said while its finishes are in
        /// front ("Your status", "Reach Club"), empty for one already passed.
        public init(status: String, title: String, note: String, open: Bool) {
            id = status
            self.title = title
            self.note = note
            self.open = open
        }
    }

    @Environment(\.theme) private var theme
    private let label: String
    @Binding private var selection: String
    private let groups: [Group]

    /// The finish at the strip's leading edge.
    @State private var front: String?
    @State private var width: CGFloat = 0

    private let tile: CGFloat = 96
    private let gap: CGFloat = 12
    /// The page's margin: the strip itself runs from edge to edge.
    private let margin: CGFloat = 20

    public init(_ label: String, selection: Binding<String>, groups: [Group]) {
        self.label = label
        _selection = selection
        self.groups = groups
    }

    public var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            HStack(alignment: .firstTextBaseline) {
                Text(label).controlLabel().foregroundStyle(theme.fgMuted)
                Spacer(minLength: 12)
                if let lit, !lit.note.isEmpty {
                    Text(lit.note)
                        .font(.caption)
                        .foregroundStyle(lit.open ? theme.accent : theme.fgMuted)
                }
            }
            .padding(.horizontal, margin)
            statuses
            strip
        }
        .onAppear { front = first(of: status(of: selection)) }
        .onChange(of: selection) { bring(status(of: selection)) }
    }

    private var statuses: some View {
        HStack(spacing: 22) {
            ForEach(groups) { group in
                let on = group.id == lit?.id
                Button { bring(group.id) } label: {
                    Text(group.title)
                        .font(.subheadline.weight(.semibold))
                        .foregroundStyle(on ? theme.accent : theme.fgMuted)
                        .lineLimit(1)
                        .minimumScaleFactor(0.7)
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(on ? .isSelected : [])
            }
        }
        .padding(.horizontal, margin)
    }

    private var strip: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(alignment: .top, spacing: gap) {
                ForEach(Tokens.cardFinishes) { item in
                    let ends = endsStatus(item)
                    swatch(item, in: groups.first { $0.id == item.status })
                        // Room after a status's last finish, and a short line in the middle of it.
                        .padding(.trailing, ends ? gap : 0)
                        .overlay(alignment: .topTrailing) { if ends { separator } }
                }
            }
            .scrollTargetLayout()
            // Room for the picked card's outline.
            .padding(.vertical, 6)
        }
        .contentMargins(.leading, margin, for: .scrollContent)
        .contentMargins(.trailing, trailing, for: .scrollContent)
        .scrollTargetBehavior(.viewAligned)
        .scrollPosition(id: $front, anchor: .leading)
        .onGeometryChange(for: CGFloat.self) { $0.size.width } action: { width = $0 }
    }

    /// Parts one status's finishes from the next (user decision 2026-12-26).
    private var separator: some View {
        Rectangle()
            .fill(theme.borderStrong)
            .frame(width: 1, height: tile / MemberCard.ratio * 0.7)
            .padding(.top, tile / MemberCard.ratio * 0.15)
            .accessibilityHidden(true)
    }

    /// The last of its status, with another status after it.
    private func endsStatus(_ item: CardFinishTokens) -> Bool {
        guard let at = Tokens.cardFinishes.firstIndex(where: { $0.name == item.name }), at + 1 < Tokens.cardFinishes.count else { return false }
        return Tokens.cardFinishes[at + 1].status != item.status
    }

    private func swatch(_ item: CardFinishTokens, in group: Group?) -> some View {
        let on = item.name == selection
        let open = group?.open ?? false
        return Button {
            selection = item.name
        } label: {
            VStack(spacing: 8) {
                finish(item, open: open)
                    .overlay {
                        if on { TokenShape(13).inset(by: -4).stroke(theme.fg, lineWidth: 2) }
                    }
                    .frame(width: tile, height: tile / MemberCard.ratio)
                    // The picked one stands out in size as well.
                    .scaleEffect(on ? 0.94 : 0.86)
                Text(tr(name: item.label))
                    .font(.caption.weight(on ? .semibold : .regular))
                    .foregroundStyle(on ? theme.fg : open ? theme.fgMuted : theme.fgSubtle)
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
                    .frame(width: tile)
            }
            .contentShape(Rectangle())
            .animation(.snappy(duration: 0.25), value: on)
        }
        .buttonStyle(FinishButton())
        .disabled(!open)
        .accessibilityLabel(open ? tr(name: item.label) : "\(tr(name: item.label)), \(group?.note ?? "")")
        .accessibilityAddTraits(on ? .isSelected : [])
    }

    /// One not theirs yet is greyed out inside a clearer edge: even a black
    /// one is still seen on a black page.
    private func finish(_ item: CardFinishTokens, open: Bool) -> some View {
        let shape = TokenShape(10)
        return shape
            .fill(item.background.gradient)
            .overlay { CardFinishGlow(item).clipShape(shape) }
            .saturation(open ? 1 : 0.15)
            .opacity(open ? 1 : 0.6)
            .overlay { shape.strokeBorder(open ? theme.border : theme.borderStrong, lineWidth: 1) }
    }

    // MARK: What is in front

    private var lit: Group? {
        let inFront = status(of: front ?? selection)
        return groups.first { $0.id == inFront }
    }

    private func status(of finish: String) -> String? {
        Tokens.cardFinishes.first { $0.name == finish }?.status
    }

    private func first(of status: String?) -> String? {
        Tokens.cardFinishes.first { $0.status == status }?.name
    }

    private func bring(_ status: String?) {
        withAnimation(.snappy(duration: 0.35)) { front = first(of: status) }
    }

    /// Enough room after the last status's finishes for them to come to the front as well.
    private var trailing: CGFloat {
        let last = CGFloat(Tokens.cardFinishes.filter { $0.status == groups.last?.id }.count)
        let taken: CGFloat = last * tile + (last - 1) * gap
        return max(margin, width - margin - taken)
    }
}

/// iOS dims a disabled plain button by itself, on top of the grey it already has:
/// the dark finishes all but disappeared.
private struct FinishButton: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label.opacity(configuration.isPressed ? 0.7 : 1)
    }
}
