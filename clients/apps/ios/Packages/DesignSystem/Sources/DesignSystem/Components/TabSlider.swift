import SwiftUI
import UIKit

/// The app's segmented "tab slider" (Bookings' lists, a brand's Invitations,
/// a profile's two tabs, Appearance), 32pt high everywhere (user decision 2026-12-26).
/// `counts` stand in bubbles beside the names, in the accent, on the thumb in
/// black, as on the web (user decision 2026-12-30).
///
/// iOS 26 and later: Apple's own segmented control on real Liquid Glass. Its
/// thumb is the member's accent, lifts into a glass lens under the finger and
/// slides with it (user decision 2026-12-23: the drawn one "feels imitated").
/// iOS 17–25: the drawn, frosted one, which taps and slides the same way.
public struct TabSlider<Value: Hashable>: View {
    private let title: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]
    private let counts: [Value: Int]
    private let height: CGFloat = 32

    public init(_ title: String, selection: Binding<Value>, options: [(value: Value, label: String)], counts: [Value: Int] = [:]) {
        self.title = title
        _selection = selection
        self.options = options
        self.counts = counts
    }

    public var body: some View {
        if #available(iOS 26.0, *) {
            GlassSegments(
                title: title,
                labels: options.map(\.label),
                counts: options.map { counts[$0.value] ?? 0 },
                index: Binding(
                    get: { options.firstIndex { $0.value == selection } ?? 0 },
                    set: { if options.indices.contains($0) { selection = options[$0].value } }
                ),
                height: height
            )
        } else {
            FrostedSlider(title: title, selection: $selection, options: options, counts: counts, height: height)
        }
    }
}

// MARK: - iOS 26 and later

@available(iOS 26.0, *)
private struct GlassSegments: View {
    let title: String
    let labels: [String]
    let counts: [Int]
    @Binding var index: Int
    let height: CGFloat
    @State private var width: CGFloat = 0

    var body: some View {
        SegmentedControl(title: title, labels: labels, counts: counts, index: $index, width: width)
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
    let counts: [Int]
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
        if control.selectedSegmentIndex != index { control.selectedSegmentIndex = index }
        control.accessibilityLabel = title
        // Only when it changes: on a page's way up this is called on every frame.
        let look = Look(size: fontSize, labels: labels, counts: counts, index: index, action: UIColor(theme.action), muted: UIColor(theme.fgMuted), chosen: UIColor(theme.actionFg))
        guard look != context.coordinator.look else { return }
        context.coordinator.look = look
        for (i, label) in labels.enumerated() {
            if counts[i] > 0 {
                // A name with its bubble is one picture: Apple's control takes a title or a picture.
                control.setImage(picture(label, count: counts[i], chosen: i == index, look), forSegmentAt: i)
            } else if control.titleForSegment(at: i) != shown(label) {
                control.setTitle(shown(label), forSegmentAt: i)
            }
        }
        control.selectedSegmentTintColor = look.action
        control.setTitleTextAttributes(attributes(look.size, theme.fgMuted), for: .normal)
        control.setTitleTextAttributes(attributes(look.size, theme.actionFg), for: .selected)
    }

    struct Look: Equatable {
        let size: CGFloat
        let labels: [String]
        let counts: [Int]
        let index: Int
        let action: UIColor
        let muted: UIColor
        let chosen: UIColor
    }

    private func picture(_ label: String, count: Int, chosen: Bool, _ look: Look) -> UIImage {
        let words = NSAttributedString(string: shown(label), attributes: attributes(look.size, chosen ? theme.actionFg : theme.fgMuted))
        // On the thumb the text's colour behind the number, elsewhere the accent.
        let font = UIFont.systemFont(ofSize: max(9, look.size - 2), weight: .bold)
        let number = NSAttributedString(string: "\(count)", attributes: [.font: font, .foregroundColor: chosen ? look.action : look.chosen])
        let text: CGSize = words.size()
        let digits: CGSize = number.size()
        let high: CGFloat = 17
        let wide: CGFloat = max(high, digits.width + 9)
        let size = CGSize(width: ceil(text.width + 5 + wide), height: max(high, ceil(text.height)))
        let image = UIGraphicsImageRenderer(size: size).image { _ in
            words.draw(at: CGPoint(x: 0, y: (size.height - text.height) / 2))
            let bubble = CGRect(x: size.width - wide, y: (size.height - high) / 2, width: wide, height: high)
            (chosen ? look.chosen : look.action).setFill()
            UIBezierPath(roundedRect: bubble, cornerRadius: high / 2).fill()
            number.draw(at: CGPoint(x: bubble.midX - digits.width / 2, y: bubble.midY - digits.height / 2))
        }.withRenderingMode(.alwaysOriginal)
        image.accessibilityLabel = "\(label) \(count)"
        return image
    }

    func sizeThatFits(_ proposal: ProposedViewSize, uiView: UISegmentedControl, context: Context) -> CGSize? {
        CGSize(width: proposal.width ?? 320, height: proposal.height ?? 32)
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
            let widest = labels.indices.map { i in
                (shown(labels[i]) as NSString).size(withAttributes: attributes(size, .black)).width + (counts[i] > 9 ? 28 : counts[i] > 0 ? 22 : 0)
            }.max() ?? 0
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
    let counts: [Value: Int]
    let height: CGFloat

    var body: some View {
        HStack(spacing: 0) {
            ForEach(Array(options.enumerated()), id: \.offset) { _, option in
                let selected = option.value == selection
                // A tap gesture, not a Button: a Button still fires when a slide
                // ends near it, which would undo the slide.
                let count: Int = counts[option.value] ?? 0
                HStack(spacing: 5) {
                    Text(option.label)
                        .controlLabel(size: 12)
                        .lineLimit(1)
                        .minimumScaleFactor(0.7)
                        .foregroundStyle(selected ? theme.actionFg : theme.fgMuted)
                    if count > 0 { bubble(count, selected: selected) }
                }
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
                    .accessibilityElement(children: .ignore)
                    .accessibilityLabel(count > 0 ? "\(option.label) \(count)" : option.label)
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

    private func bubble(_ count: Int, selected: Bool) -> some View {
        Text("\(count)")
            .font(.system(size: 10, weight: .bold))
            .monospacedDigit()
            .foregroundStyle(selected ? theme.action : theme.actionFg)
            .padding(.horizontal, 4)
            .frame(minWidth: 17, minHeight: 17)
            .background(selected ? theme.actionFg : theme.action, in: Capsule())
    }
}
