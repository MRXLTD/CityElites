import SwiftUI
import UIKit

/// The app's segmented "tab slider" (Bookings' lists, a brand's Invitations,
/// a profile's two tabs, Appearance), 32pt high everywhere (user decision 2026-12-26).
/// Neutral, as in Apple's own apps: plain words, a dark thumb (light mode: a white
/// one), no accent (user decision 2026-12-30). `counts` stand in bubbles beside the names, those of
/// `alerts` red: something waits for an answer.
///
/// iOS 26 and later: Apple's own segmented control on real Liquid Glass. Its
/// thumb lifts into a glass lens under the finger and
/// slides with it (user decision 2026-12-23: the drawn one "feels imitated").
/// iOS 17–25: the drawn, frosted one, which taps and slides the same way.
public struct TabSlider<Value: Hashable>: View {
    private let title: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]
    private let counts: [Value: Int]
    private let alerts: Set<Value>
    private let height: CGFloat = 32

    public init(_ title: String, selection: Binding<Value>, options: [(value: Value, label: String)], counts: [Value: Int] = [:], alerts: Set<Value> = []) {
        self.title = title
        _selection = selection
        self.options = options
        self.counts = counts
        self.alerts = alerts
    }

    public var body: some View {
        if #available(iOS 26.0, *) {
            GlassSegments(
                title: title,
                labels: options.map(\.label),
                counts: options.map { counts[$0.value] ?? 0 },
                alerts: options.map { alerts.contains($0.value) },
                index: Binding(
                    get: { options.firstIndex { $0.value == selection } ?? 0 },
                    set: { if options.indices.contains($0) { selection = options[$0].value } }
                ),
                height: height
            )
        } else {
            FrostedSlider(title: title, selection: $selection, options: options, counts: counts, alerts: alerts, height: height)
        }
    }
}

// MARK: - iOS 26 and later

@available(iOS 26.0, *)
private struct GlassSegments: View {
    let title: String
    let labels: [String]
    let counts: [Int]
    let alerts: [Bool]
    @Binding var index: Int
    let height: CGFloat
    @State private var width: CGFloat = 0

    var body: some View {
        SegmentedControl(title: title, labels: labels, counts: counts, alerts: alerts, index: $index, width: width)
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
    let alerts: [Bool]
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
        let look = Look(size: fontSize, labels: labels, counts: counts, index: index, words: UIColor(theme.fg), digits: UIColor(theme.bg))
        guard look != context.coordinator.look else { return }
        context.coordinator.look = look
        for (i, label) in labels.enumerated() {
            if counts[i] > 0 {
                // A name with its bubble is one picture: Apple's control takes a title or a picture.
                control.setImage(picture(label, count: counts[i], alert: alerts[i], look), forSegmentAt: i)
            } else if control.titleForSegment(at: i) != shown(label) {
                control.setTitle(shown(label), forSegmentAt: i)
            }
        }
        // Neutral, as in Apple's own apps: no accent (user decision 2026-12-30).
        control.selectedSegmentTintColor = UIColor(theme.bg)
        control.setTitleTextAttributes(attributes(look.size, theme.fg), for: .normal)
        control.setTitleTextAttributes(attributes(look.size, theme.fg), for: .selected)
    }

    struct Look: Equatable {
        let size: CGFloat
        let labels: [String]
        let counts: [Int]
        let index: Int
        let words: UIColor
        let digits: UIColor
    }

    private func picture(_ label: String, count: Int, alert: Bool, _ look: Look) -> UIImage {
        let words = NSAttributedString(string: shown(label), attributes: attributes(look.size, theme.fg))
        let font = UIFont.systemFont(ofSize: max(9, look.size - 2), weight: .bold)
        let number = NSAttributedString(string: "\(count)", attributes: [.font: font, .foregroundColor: alert ? UIColor(theme.onPhoto) : look.digits])
        let text: CGSize = words.size()
        let digits: CGSize = number.size()
        let high: CGFloat = 17
        let wide: CGFloat = max(high, digits.width + 9)
        let size = CGSize(width: ceil(text.width + 5 + wide), height: max(high, ceil(text.height)))
        let image = UIGraphicsImageRenderer(size: size).image { _ in
            words.draw(at: CGPoint(x: 0, y: (size.height - text.height) / 2))
            let bubble = CGRect(x: size.width - wide, y: (size.height - high) / 2, width: wide, height: high)
            (alert ? UIColor(theme.badge) : look.words.withAlphaComponent(0.88)).setFill()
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

    private func shown(_ label: String) -> String { label }

    private func attributes(_ size: CGFloat, _ color: Color) -> [NSAttributedString.Key: Any] {
        [.font: UIFont.systemFont(ofSize: size, weight: .medium), .foregroundColor: UIColor(color)]
    }

    /// 14pt, or a little smaller when a label ("Requests 12") would be cut off.
    private var fontSize: CGFloat {
        guard width > 0, !labels.isEmpty else { return 14 }
        let room = width / CGFloat(labels.count) - 14
        for size in stride(from: CGFloat(14), through: 9, by: -0.5) {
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
    let alerts: Set<Value>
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
                        .font(.system(size: 14, weight: .medium))
                        .lineLimit(1)
                        .minimumScaleFactor(0.7)
                        .foregroundStyle(theme.fg)
                    if count > 0 { bubble(count, alert: alerts.contains(option.value)) }
                }
                    .padding(.horizontal, 6)
                    .frame(maxWidth: .infinity, minHeight: height)
                    .background {
                        if selected {
                            Capsule().fill(theme.bg.opacity(0.75)).matchedGeometryEffect(id: "selected", in: namespace)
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

    private func bubble(_ count: Int, alert: Bool) -> some View {
        Text("\(count)")
            .font(.system(size: 10, weight: .bold))
            .monospacedDigit()
            .foregroundStyle(alert ? theme.onPhoto : theme.bg)
            .padding(.horizontal, 4)
            .frame(minWidth: 17, minHeight: 17)
            .background(alert ? theme.badge : theme.fg.opacity(0.88), in: Capsule())
    }
}
