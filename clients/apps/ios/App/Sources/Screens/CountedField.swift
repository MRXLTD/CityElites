import DesignSystem
import SwiftUI

/// A short text with room for so many letters, which says how many are used
/// (user decision 2026-12-26). The block around it saves it.
struct CountedField: View {
    @Environment(\.theme) private var theme
    let label: String
    @Binding var text: String
    let max: Int
    /// A few lines, or one that wraps.
    var lines: ClosedRange<Int> = 1 ... 3
    /// One line stays one line: the keyboard's return leaves it.
    var isLine = true
    @FocusState private var focused: Bool

    var body: some View {
        VStack(alignment: .trailing, spacing: 6) {
            TextField(label, text: $text, axis: .vertical)
                .lineLimit(lines)
                .focused($focused)
                .submitLabel(isLine ? .done : .return)
                .onChange(of: text) { _, typed in
                    if isLine, typed.contains("\n") {
                        text = typed.replacingOccurrences(of: "\n", with: "")
                        focused = false
                    } else if typed.count > max {
                        text = String(typed.prefix(max))
                    }
                }
            Text("\(text.count) / \(max)")
                .font(.footnote)
                .monospacedDigit()
                .foregroundStyle(theme.fgSubtle)
                .accessibilityLabel("\(text.count) of \(max) characters")
        }
    }
}
