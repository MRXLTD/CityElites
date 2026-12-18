import SwiftUI
import UIKit

/// The system segmented control with segments that can be shown but not
/// picked (SwiftUI's segmented `Picker` cannot disable one segment). Used for
/// card shimmers that the member's status has not unlocked yet: they stay in
/// view, dimmed by the system (user decision 2026-12-18).
public struct SegmentedPicker: UIViewRepresentable {
    public struct Option: Equatable {
        public let value: String
        public let title: String
        public let enabled: Bool
        public init(_ value: String, _ title: String, enabled: Bool = true) {
            self.value = value
            self.title = title
            self.enabled = enabled
        }
    }

    @Binding var selection: String
    let options: [Option]

    public init(selection: Binding<String>, options: [Option]) {
        _selection = selection
        self.options = options
    }

    public func makeUIView(context: Context) -> UISegmentedControl {
        let control = UISegmentedControl()
        control.addTarget(context.coordinator, action: #selector(Coordinator.changed(_:)), for: .valueChanged)
        control.setContentHuggingPriority(.defaultLow, for: .horizontal)
        return control
    }

    public func updateUIView(_ control: UISegmentedControl, context: Context) {
        context.coordinator.parent = self
        if control.numberOfSegments != options.count || (0..<options.count).contains(where: { control.titleForSegment(at: $0) != options[$0].title }) {
            control.removeAllSegments()
            for (i, option) in options.enumerated() {
                control.insertSegment(withTitle: option.title, at: i, animated: false)
            }
        }
        for (i, option) in options.enumerated() {
            control.setEnabled(option.enabled, forSegmentAt: i)
        }
        control.selectedSegmentIndex = options.firstIndex { $0.value == selection } ?? UISegmentedControl.noSegment
    }

    public func makeCoordinator() -> Coordinator { Coordinator(parent: self) }

    @MainActor
    public final class Coordinator: NSObject {
        var parent: SegmentedPicker
        init(parent: SegmentedPicker) { self.parent = parent }

        @objc func changed(_ control: UISegmentedControl) {
            let i = control.selectedSegmentIndex
            guard parent.options.indices.contains(i), parent.options[i].enabled else { return }
            parent.selection = parent.options[i].value
        }
    }
}
