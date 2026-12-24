import SwiftUI
import UIKit

/// The app's segmented "tab slider" (Bookings' lists, the Inbox's two tabs,
/// Discover's Sort and Show, Appearance), 40pt high everywhere; the ones below
/// a page's title get lower as it scrolls (`TabPages`).
///
/// iOS 26 and later: Apple's own segmented control on real Liquid Glass. Its
/// thumb is the member's accent, lifts into a glass lens under the finger and
/// slides with it (user decision 2026-12-23: the drawn one "feels imitated").
/// iOS 17–25: the drawn, frosted one, which taps and slides the same way.
public struct TabSlider<Value: Hashable>: View {
    private let title: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]
    private let height: CGFloat

    public init(_ title: String, selection: Binding<Value>, options: [(value: Value, label: String)], height: CGFloat = 40) {
        self.title = title
        _selection = selection
        self.options = options
        self.height = height
    }

    public var body: some View {
        if #available(iOS 26.0, *) {
            GlassSegments(
                title: title,
                labels: options.map(\.label),
                index: Binding(
                    get: { options.firstIndex { $0.value == selection } ?? 0 },
                    set: { if options.indices.contains($0) { selection = options[$0].value } }
                ),
                height: height
            )
        } else {
            FrostedSlider(title: title, selection: $selection, options: options, height: height)
        }
    }
}

// MARK: - iOS 26 and later

@available(iOS 26.0, *)
private struct GlassSegments: View {
    let title: String
    let labels: [String]
    @Binding var index: Int
    let height: CGFloat
    @State private var width: CGFloat = 0

    var body: some View {
        SegmentedControl(title: title, labels: labels, index: $index, width: width)
            .frame(height: height)
            .frame(maxWidth: .infinity)
            .onGeometryChange(for: CGFloat.self) { $0.size.width } action: { width = $0 }
            .glassEffect(.regular.interactive(), in: .capsule)
            .sensoryFeedback(.selection, trigger: index)
    }
}

private struct SegmentedControl: UIViewRepresentable {
    @Environment(\.theme) private var theme
    let title: String
    let labels: [String]
    @Binding var index: Int
    let width: CGFloat

    func makeUIView(context: Context) -> UISegmentedControl {
        let control = UISegmentedControl(items: labels.map(shown))
        control.addTarget(context.coordinator, action: #selector(Coordinator.changed(_:)), for: .valueChanged)
        // Inside a scrolling page a finger that moves a little cancels the
        // control's own tap, so it took several (user report 2026-12-23): this
        // one still counts. When both fire they choose the same segment.
        let tap = UITapGestureRecognizer(target: context.coordinator, action: #selector(Coordinator.tapped(_:)))
        tap.cancelsTouchesInView = false
        tap.delegate = context.coordinator
        control.addGestureRecognizer(tap)
        control.setContentHuggingPriority(.defaultLow, for: .vertical)
        control.setContentHuggingPriority(.defaultLow, for: .horizontal)
        control.setContentCompressionResistancePriority(.defaultLow, for: .horizontal)
        control.accessibilityIdentifier = "tabslider"
        return control
    }

    func updateUIView(_ control: UISegmentedControl, context: Context) {
        context.coordinator.index = $index
        if control.numberOfSegments != labels.count {
            control.removeAllSegments()
            for (i, label) in labels.enumerated() { control.insertSegment(withTitle: shown(label), at: i, animated: false) }
        }
        for (i, label) in labels.enumerated() where control.titleForSegment(at: i) != shown(label) {
            control.setTitle(shown(label), forSegmentAt: i)
        }
        if control.selectedSegmentIndex != index { control.selectedSegmentIndex = index }
        control.accessibilityLabel = title
        // Only when it changes: on a page's way up this is called on every frame.
        let look = Look(size: fontSize, action: UIColor(theme.action), muted: UIColor(theme.fgMuted), chosen: UIColor(theme.actionFg))
        guard look != context.coordinator.look else { return }
        context.coordinator.look = look
        control.selectedSegmentTintColor = look.action
        control.setTitleTextAttributes(attributes(look.size, theme.fgMuted), for: .normal)
        control.setTitleTextAttributes(attributes(look.size, theme.actionFg), for: .selected)
    }

    struct Look: Equatable {
        let size: CGFloat
        let action: UIColor
        let muted: UIColor
        let chosen: UIColor
    }

    func sizeThatFits(_ proposal: ProposedViewSize, uiView: UISegmentedControl, context: Context) -> CGSize? {
        CGSize(width: proposal.width ?? 320, height: proposal.height ?? 40)
    }

    func makeCoordinator() -> Coordinator { Coordinator(index: $index) }

    @MainActor
    final class Coordinator: NSObject, UIGestureRecognizerDelegate {
        var index: Binding<Int>
        var look: Look?
        init(index: Binding<Int>) { self.index = index }
        @objc func changed(_ control: UISegmentedControl) { index.wrappedValue = control.selectedSegmentIndex }

        @objc func tapped(_ tap: UITapGestureRecognizer) {
            guard let control = tap.view as? UISegmentedControl, control.numberOfSegments > 0, control.bounds.width > 0 else { return }
            let slot = control.bounds.width / CGFloat(control.numberOfSegments)
            let wanted = min(max(Int(tap.location(in: control).x / slot), 0), control.numberOfSegments - 1)
            if control.selectedSegmentIndex != wanted { control.selectedSegmentIndex = wanted }
            if index.wrappedValue != wanted { index.wrappedValue = wanted }
        }

        func gestureRecognizer(_: UIGestureRecognizer, shouldRecognizeSimultaneouslyWith _: UIGestureRecognizer) -> Bool { true }
    }

    private func shown(_ label: String) -> String { theme.tokens.type.controlUppercase ? label.uppercased() : label }

    private func attributes(_ size: CGFloat, _ color: Color) -> [NSAttributedString.Key: Any] {
        [.font: UIFont.systemFont(ofSize: size, weight: weight), .kern: size * theme.tokens.type.controlTrackingEm, .foregroundColor: UIColor(color)]
    }

    private var weight: UIFont.Weight {
        switch theme.tokens.type.controlWeight {
        case ..<450: return .regular
        case ..<550: return .medium
        case ..<650: return .semibold
        default: return .bold
        }
    }

    /// 12pt, or a little smaller when a label ("Requests 12") would be cut off.
    private var fontSize: CGFloat {
        guard width > 0, !labels.isEmpty else { return 12 }
        let room = width / CGFloat(labels.count) - 14
        for size in stride(from: CGFloat(12), through: 9, by: -0.5) {
            let widest = labels.map { (shown($0) as NSString).size(withAttributes: attributes(size, .black)).width }.max() ?? 0
            if widest <= room { return size }
        }
        return 9
    }
}

// MARK: - iOS 17 to 25

private struct FrostedSlider<Value: Hashable>: View {
    @Environment(\.theme) private var theme
    @Namespace private var namespace
    @State private var width: CGFloat = 0
    let title: String
    @Binding var selection: Value
    let options: [(value: Value, label: String)]
    let height: CGFloat

    var body: some View {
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
                    .frame(maxWidth: .infinity, minHeight: height)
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
