import SwiftUI

/// A filled field with its label in small caps above it (the web's TextField).
/// Put a TextField or SecureField inside. A single line is a capsule, like the
/// buttons (iOS 26); a field that grows to several lines (`multiline`) keeps
/// rounded corners, as text that wraps does not sit in a capsule.
public struct FilledField<Content: View>: View {
    @Environment(\.theme) private var theme
    private let label: String
    private let content: Content
    private let multiline: Bool
    private let named: Bool

    /// `named`: false when the parts inside say their own names (a phone number and its country).
    public init(_ label: String, multiline: Bool = false, named: Bool = true, @ViewBuilder content: () -> Content) {
        self.label = label
        self.multiline = multiline
        self.named = named
        self.content = content()
    }

    public var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(label)
                .controlLabel(size: 11)
                .foregroundStyle(theme.fgMuted)
                .accessibilityHidden(true)
            if named { box.accessibilityLabel(label) } else { box }
        }
    }

    private var box: some View {
        content
            .font(.body)
            .foregroundStyle(theme.fg)
            .tint(theme.accent)
            .padding(.horizontal, 16)
            .frame(minHeight: 50)
            .background(theme.surface, in: TokenShape(radius))
            .overlay { TokenShape(radius).strokeBorder(theme.border, lineWidth: 1) }
    }

    private var radius: Double { multiline ? theme.radius.lg : theme.radius.control }
}

/// A short message under a form: what went wrong, in the negative colour.
public struct FormMessage: View {
    @Environment(\.theme) private var theme
    private let text: String

    public init(_ text: String) {
        self.text = text
    }

    public var body: some View {
        Label(text, systemImage: "exclamationmark.circle")
            .font(.subheadline)
            .foregroundStyle(theme.negative)
            .frame(maxWidth: .infinity, alignment: .leading)
            .accessibilityAddTraits(.isStaticText)
    }
}
