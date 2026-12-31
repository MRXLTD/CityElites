import DesignSystem
import SwiftUI

/// Pills in one line that scrolls sideways; where they are wider than the screen a round
/// button unfolds all of them (user decision 2026-12-30; the web's `FoldChips`).
struct FoldChips: View {
    @Environment(\.theme) private var theme
    let label: String
    @Binding var selection: String
    let options: [(value: String, label: String)]
    @State private var open = false
    @State private var room: CGFloat = 0
    @State private var needed: CGFloat = 0

    private var isWider: Bool { needed > room + 1 }

    var body: some View {
        HStack(alignment: .top, spacing: 8) {
            Group {
                if open, isWider { FlowLayout(spacing: 8) { chips } } else { line }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .onGeometryChange(for: CGFloat.self) { $0.size.width } action: { room = $0 }
            .background(alignment: .leading) { measure }
            if isWider {
                Button { withAnimation(.snappy) { open.toggle() } } label: {
                    Image(systemName: "chevron.down")
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(theme.fg)
                        .rotationEffect(.degrees(open ? 180 : 0))
                        .frame(width: 32, height: 32)
                        .choiceGlass(Circle(), on: false)
                        .padding(.vertical, 6)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(open ? tr("Show fewer niches") : tr("Show every niche"))
            }
        }
        .sensoryFeedback(.selection, trigger: selection)
        .accessibilityElement(children: .contain)
        .accessibilityLabel(label)
    }

    private var line: some View {
        ScrollViewReader { reader in
            ScrollView(.horizontal, showsIndicators: false) { HStack(spacing: 8) { chips } }
                // Cut off at the sides only: the pills' soft shadows, cut off below, were a grey box.
                .scrollClipDisabled()
                .clipShape(SidesOnly(cut: isWider))
                .onChange(of: selection) { withAnimation(.snappy) { reader.scrollTo(selection) } }
        }
    }

    /// How wide all of them are, whatever is shown.
    private var measure: some View {
        HStack(spacing: 8) { chips }
            .fixedSize()
            .hidden()
            .onGeometryChange(for: CGFloat.self) { $0.size.width } action: { needed = $0 }
            .frame(width: 0, alignment: .leading)
            .allowsHitTesting(false)
            .accessibilityHidden(true)
    }

    private var chips: some View {
        ForEach(options, id: \.value) { option in
            let on: Bool = option.value == selection
            Button { selection = option.value } label: {
                Text(option.label)
                    .controlLabel(size: 11)
                    .lineLimit(1)
                    .padding(.horizontal, 16)
                    .frame(height: 32)
                    .choiceGlass(Capsule(), on: on)
                    .padding(.vertical, 6)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .id(option.value)
            .accessibilityAddTraits(on ? .isSelected : [])
        }
    }
}

private struct SidesOnly: Shape {
    let cut: Bool

    func path(in rect: CGRect) -> Path { Path(rect.insetBy(dx: cut ? 0 : -60, dy: -40)) }
}
