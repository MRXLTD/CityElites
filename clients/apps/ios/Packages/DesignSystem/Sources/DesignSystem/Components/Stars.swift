import SwiftUI

/// One to five stars as a choice (the web's `Stars`; user decision 2026-12-25).
public struct StarPicker: View {
    @Environment(\.theme) private var theme
    private let label: String
    @Binding private var value: Int

    public init(_ label: String, value: Binding<Int>) {
        self.label = label
        _value = value
    }

    public var body: some View {
        HStack(spacing: 2) {
            ForEach(1 ... 5, id: \.self) { n in
                Button { value = n } label: {
                    Image(systemName: n <= value ? "star.fill" : "star")
                        .font(.system(size: 26, weight: .medium))
                        .foregroundStyle(n <= value ? theme.accent : theme.fgSubtle)
                        .frame(width: 50, height: 50)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(tr("\(n) of 5 stars"))
                .accessibilityAddTraits(n == value ? .isSelected : [])
            }
        }
        // In the middle, above the button (user decision 2026-12-26).
        .frame(maxWidth: .infinity)
        .accessibilityElement(children: .contain)
        .accessibilityLabel(label)
        .sensoryFeedback(.selection, trigger: value)
    }
}

/// Stars someone has given.
public struct StarRow: View {
    @Environment(\.theme) private var theme
    private let value: Int

    public init(_ value: Int) {
        self.value = value
    }

    public var body: some View {
        HStack(spacing: 4) {
            ForEach(1 ... 5, id: \.self) { n in
                Image(systemName: n <= value ? "star.fill" : "star")
                    .font(.system(size: 15, weight: .medium))
                    .foregroundStyle(n <= value ? theme.accent : theme.fgSubtle)
            }
        }
        .accessibilityElement()
        .accessibilityLabel(tr("\(value) of 5 stars"))
    }
}
