import SwiftUI

/// A one-time code as separate boxes (the web's CodeInput). One real text
/// field sits under the boxes with `.oneTimeCode`, so the keyboard offers the
/// code from Messages or Mail above the keys; the boxes only draw what it
/// holds. `onComplete` runs once all digits are in. A wrong code: bump
/// `shakes` and clear `code`.
public struct CodeField: View {
    @Environment(\.theme) private var theme
    @Binding private var code: String
    private let length: Int
    private let shakes: Int
    private let disabled: Bool
    private let onComplete: (String) -> Void
    @FocusState private var focused: Bool

    public init(code: Binding<String>, length: Int = 6, shakes: Int = 0, disabled: Bool = false, onComplete: @escaping (String) -> Void) {
        _code = code
        self.length = length
        self.shakes = shakes
        self.disabled = disabled
        self.onComplete = onComplete
    }

    public var body: some View {
        ZStack {
            TextField("", text: $code)
                .textContentType(.oneTimeCode)
                .keyboardType(.numberPad)
                .focused($focused)
                .foregroundStyle(.clear)
                .tint(.clear)
                .disabled(disabled)
                .accessibilityLabel(tr("Login code"))
                .onChange(of: code) { _, value in
                    let digits = String(value.filter(\.isNumber).prefix(length))
                    if digits != value {
                        code = digits
                        return
                    }
                    if digits.count == length { onComplete(digits) }
                }
            HStack(spacing: 8) {
                ForEach(0 ..< length, id: \.self) { index in
                    box(index)
                }
            }
            .contentShape(Rectangle())
            .onTapGesture { focused = true }
            .accessibilityHidden(true)
        }
        .modifier(Shake(amount: CGFloat(shakes)))
        .animation(.linear(duration: 0.36), value: shakes)
        .onAppear { focused = true }
        .sensoryFeedback(.error, trigger: shakes)
    }

    private func box(_ index: Int) -> some View {
        let chars = Array(code)
        let active = focused && !disabled && index == min(chars.count, length - 1)
        return Text(index < chars.count ? String(chars[index]) : "")
            .font(Typography.display(30, theme: theme, relativeTo: .title))
            .foregroundStyle(theme.fg)
            .frame(maxWidth: .infinity)
            .frame(height: 62)
            .background(theme.surface, in: TokenShape(theme.radius.md))
            .overlay {
                TokenShape(theme.radius.md)
                    .strokeBorder(active ? theme.action : (shakes > 0 && code.isEmpty ? theme.negative : theme.border), lineWidth: active ? 2 : 1)
            }
    }
}

/// Sideways shake, three times per step of `amount`.
private struct Shake: GeometryEffect {
    var amount: CGFloat
    var animatableData: CGFloat {
        get { amount }
        set { amount = newValue }
    }

    func effectValue(size: CGSize) -> ProjectionTransform {
        ProjectionTransform(CGAffineTransform(translationX: 8 * sin(amount * .pi * 6), y: 0))
    }
}
