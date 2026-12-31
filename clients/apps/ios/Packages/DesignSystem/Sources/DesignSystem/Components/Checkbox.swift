import SwiftUI

/// A tick on neutral glass, neither green nor in the accent (user decision 2026-12-31; the web's `Checkbox` keeps the accent). With
/// `title` it is a whole row; without, the label is only spoken.
public struct Checkbox: View {
    @Environment(\.theme) private var theme
    private let label: String
    private let showsLabel: Bool
    @Binding private var isOn: Bool

    public init(_ label: String, isOn: Binding<Bool>, showsLabel: Bool = true) {
        self.label = label
        _isOn = isOn
        self.showsLabel = showsLabel
    }

    public var body: some View {
        Button { isOn.toggle() } label: {
            HStack(spacing: 12) {
                mark
                if showsLabel {
                    Text(label).foregroundStyle(theme.fg).multilineTextAlignment(.leading)
                    Spacer(minLength: 0)
                }
            }
            .frame(minWidth: 44, minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(label)
        .accessibilityValue(isOn ? tr("On") : tr("Off"))
        .accessibilityAddTraits(isOn ? .isSelected : [])
        .sensoryFeedback(.selection, trigger: isOn)
    }

    private var mark: some View {
        let shape = RoundedRectangle(cornerRadius: 7, style: .continuous)
        return Image(systemName: "checkmark")
            .font(.system(size: 13, weight: .bold))
            .foregroundStyle(theme.fg)
            .opacity(isOn ? 1 : 0)
            .frame(width: 24, height: 24)
            .neutralGlass(shape, on: isOn)
    }
}
