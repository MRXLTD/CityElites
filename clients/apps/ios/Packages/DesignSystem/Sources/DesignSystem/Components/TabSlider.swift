import SwiftUI

/// The app's segmented "tab slider" (Bookings' lists, Discover's Sort and
/// Show, Appearance): taller than the system control, and every option's whole
/// slot is its tap area, so a tap never lands in a gap (user decision
/// 2026-12-18). The selected option is an accent capsule that slides.
public struct TabSlider<Value: Hashable>: View {
    @Environment(\.theme) private var theme
    @Namespace private var namespace
    private let title: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]

    public init(_ title: String, selection: Binding<Value>, options: [(value: Value, label: String)]) {
        self.title = title
        _selection = selection
        self.options = options
    }

    public var body: some View {
        HStack(spacing: 0) {
            ForEach(Array(options.enumerated()), id: \.offset) { _, option in
                let selected = option.value == selection
                Button {
                    guard !selected else { return }
                    withAnimation(.snappy(duration: 0.25)) { selection = option.value }
                } label: {
                    Text(option.label)
                        .controlLabel(size: 11)
                        .lineLimit(1)
                        .minimumScaleFactor(0.7)
                        .foregroundStyle(selected ? theme.actionFg : theme.fgMuted)
                        .padding(.horizontal, 6)
                        .frame(maxWidth: .infinity, minHeight: 44)
                        .background {
                            if selected {
                                Capsule().fill(theme.action).matchedGeometryEffect(id: "selected", in: namespace)
                            }
                        }
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(option.label)
                .accessibilityAddTraits(selected ? .isSelected : [])
            }
        }
        .padding(4)
        .background(theme.surface, in: Capsule())
        .overlay { Capsule().strokeBorder(theme.border, lineWidth: 1) }
        .sensoryFeedback(.selection, trigger: selection)
        .accessibilityElement(children: .contain)
        .accessibilityLabel(title)
        .accessibilityIdentifier("tabslider")
    }
}
