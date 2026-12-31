import DesignSystem
import SwiftUI
import UIKit

/// A Member card's number as the card prints it, in two blocks: the space comes
/// right after the fourth digit (user decision 2026-12-26). UIKit's own field:
/// a SwiftUI one that is rewritten while somebody types quickly loses digits.
struct CardNumberField: UIViewRepresentable {
    @Environment(\.theme) private var theme
    @Binding var number: String
    /// Opens the keyboard with the page.
    var opensKeyboard = false

    func makeUIView(context: Context) -> UITextField {
        let field = UITextField()
        field.delegate = context.coordinator
        field.keyboardType = .numberPad
        field.placeholder = "0000 0000"
        field.accessibilityLabel = tr("Card number")
        field.adjustsFontForContentSizeCategory = true
        field.font = UIFontMetrics(forTextStyle: .body).scaledFont(for: .monospacedDigitSystemFont(ofSize: 17, weight: .regular))
        field.setContentHuggingPriority(.required, for: .vertical)
        field.setContentCompressionResistancePriority(.defaultLow, for: .horizontal)
        if opensKeyboard {
            // Once the page has slid in.
            Task { @MainActor in
                try? await Task.sleep(for: .seconds(0.45))
                // Gone already: on the next page it would open a keyboard for nothing.
                if field.window != nil { field.becomeFirstResponder() }
            }
        }
        return field
    }

    func updateUIView(_ field: UITextField, context: Context) {
        context.coordinator.number = $number
        field.textColor = UIColor(theme.fg)
        field.tintColor = UIColor(theme.accent)
        if field.text != number { field.text = number }
    }

    func makeCoordinator() -> Coordinator { Coordinator(number: $number) }

    @MainActor
    final class Coordinator: NSObject, UITextFieldDelegate {
        var number: Binding<String>

        init(number: Binding<String>) { self.number = number }

        func textField(_ field: UITextField, shouldChangeCharactersIn range: NSRange, replacementString string: String) -> Bool {
            let text: String = field.text ?? ""
            guard let changed = Range(range, in: text) else { return false }
            var before: String = text[..<changed.lowerBound].filter(\.isNumber)
            let after: String = text[changed.upperBound...].filter(\.isNumber)
            let typed: String = string.filter(\.isNumber)
            // Deleting the space takes the digit before it, or it would come back at once.
            if string.isEmpty, text[changed] == " " { before = String(before.dropLast()) }
            let shown: String = MemberCardCode.shown(before + typed + after)
            field.text = shown
            let digits: Int = min(before.count + typed.count, 8)
            let place: Int = min(digits >= 4 ? digits + 1 : digits, shown.count)
            if let caret = field.position(from: field.beginningOfDocument, offset: place) {
                field.selectedTextRange = field.textRange(from: caret, to: caret)
            }
            number.wrappedValue = shown
            return false
        }
    }
}
