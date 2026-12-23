import SwiftUI

/// The app's segmented "tab slider" (Bookings' lists, Discover's Sort and
/// Show, Appearance): on Liquid Glass (frosted
/// before iOS 26), and every option's whole slot is its tap area, so a tap
/// never lands in a gap (user decisions 2026-12-18, 2026-12-19). The selected
/// option is an accent capsule that slides, and a finger can slide it across
/// the options like the tab bar (user decision 2026-12-19). Rows are 40pt,
/// the same everywhere (Bookings, Discover, Appearance).
public struct TabSlider<Value: Hashable>: View {
    @Environment(\.theme) private var theme
    @Namespace private var namespace
    @State private var width: CGFloat = 0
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
                // A tap gesture, not a Button: a Button still fires when a slide
                // ends near it, which would undo the slide.
                Text(option.label)
                    .controlLabel(size: 12)
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
                    .foregroundStyle(selected ? theme.actionFg : theme.fgMuted)
                    .padding(.horizontal, 6)
                    .frame(maxWidth: .infinity, minHeight: 40)
                    .background {
                        if selected {
                            Capsule().fill(theme.action).matchedGeometryEffect(id: "selected", in: namespace)
                        }
                    }
                    .contentShape(Rectangle())
                    .onTapGesture {
                        guard !selected else { return }
                        withAnimation(.snappy(duration: 0.25)) { selection = option.value }
                    }
                    .accessibilityLabel(option.label)
                    .accessibilityAddTraits(selected ? [.isButton, .isSelected] : .isButton)
            }
        }
        .padding(3)
        .background { GeometryReader { g in Color.clear.onAppear { width = g.size.width }.onChange(of: g.size.width) { _, w in width = w } } }
        // Slide a finger across: the option under it is selected as it passes.
        .simultaneousGesture(
            DragGesture(minimumDistance: 6)
                .onChanged { drag in
                    // Sideways only: a page scroll that starts here changes nothing.
                    guard width > 6, !options.isEmpty, abs(drag.translation.width) > abs(drag.translation.height) else { return }
                    let slot = (width - 6) / CGFloat(options.count)
                    let index = min(max(Int((drag.location.x - 3) / slot), 0), options.count - 1)
                    let value = options[index].value
                    if value != selection { withAnimation(.snappy(duration: 0.2)) { selection = value } }
                }
        )
        .glassSurface(Capsule(), interactive: true)
        .sensoryFeedback(.selection, trigger: selection)
        .accessibilityElement(children: .contain)
        .accessibilityLabel(title)
        .accessibilityIdentifier("tabslider")
    }
}
