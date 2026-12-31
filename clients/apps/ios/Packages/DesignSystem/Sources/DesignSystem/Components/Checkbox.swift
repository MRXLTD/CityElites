import SwiftUI

/// A tick: a square that fills with the system's green, like a switch (user decision 2026-12-30; the web's `Checkbox` keeps the accent). With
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
        RoundedRectangle(cornerRadius: 6, style: .continuous)
            .fill(isOn ? theme.switchOn : Color.clear)
            .strokeBorder(isOn ? Color.clear : theme.fgMuted, lineWidth: 1.5)
            .frame(width: 24, height: 24)
            .overlay {
                if isOn {
                    Image(systemName: "checkmark").font(.system(size: 13, weight: .bold)).foregroundStyle(.white)
                }
            }
    }
}
