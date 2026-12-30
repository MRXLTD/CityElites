import SwiftUI

/// Ways to show the same list, as round icon buttons beside a title (Discover's grid
/// and list, user decision 2026-12-30). The labels are for VoiceOver only.
public struct ViewSwitch<Value: Hashable>: View {
    public struct Option {
        let value: Value
        let label: String
        let systemImage: String

        public init(_ value: Value, _ label: String, systemImage: String) {
            self.value = value
            self.label = label
            self.systemImage = systemImage
        }
    }

    @Environment(\.theme) private var theme
    private let label: String
    @Binding private var selection: Value
    private let options: [Option]

    public init(_ label: String, selection: Binding<Value>, options: [Option]) {
        self.label = label
        _selection = selection
        self.options = options
    }

    public var body: some View {
        HStack(spacing: 4) {
            ForEach(options, id: \.value) { option in button(option) }
        }
        .sensoryFeedback(.selection, trigger: selection)
        .accessibilityElement(children: .contain)
        .accessibilityLabel(label)
    }

    private func button(_ option: Option) -> some View {
        let on: Bool = option.value == selection
        return Button { selection = option.value } label: {
            Image(systemName: option.systemImage)
                .font(.system(size: 16, weight: .medium))
                .foregroundStyle(on ? theme.actionFg : theme.fg)
                .frame(width: 40, height: 40)
                .background(on ? theme.action : theme.surface, in: Circle())
                .overlay { Circle().strokeBorder(theme.border, lineWidth: 1).opacity(on ? 0 : 1) }
                .animation(.snappy(duration: 0.25), value: on)
                .frame(width: 44, height: 44)
                .contentShape(Circle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(option.label)
        .accessibilityAddTraits(on ? .isSelected : [])
    }
}
