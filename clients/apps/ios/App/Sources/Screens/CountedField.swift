import DesignSystem
import SwiftUI

/// How much is typed (user decision 2026-12-30; the web's `Count`): of the least that is
/// needed, "12/30", with a tick once it is enough; near the most, of the most there may be.
struct CountLine: View {
    @Environment(\.theme) private var theme
    let text: String
    var min = 0
    let max: Int

    var body: some View {
        let typed: Int = min > 0 ? text.trimmingCharacters(in: .whitespacesAndNewlines).count : text.count
        let full: Bool = Double(text.count) >= Double(max) * 0.9
        HStack(spacing: 4) {
            if min > 0, typed >= min, !full { Image(systemName: "checkmark").font(.caption2.weight(.bold)).foregroundStyle(theme.accent) }
            Text(full || min == 0 ? "\(text.count)/\(max)" : "\(typed)/\(min)")
        }
        .font(.caption)
        .monospacedDigit()
        .foregroundStyle(theme.fgMuted)
        .frame(maxWidth: .infinity, alignment: .trailing)
        .padding(.horizontal, 4)
        .accessibilityHidden(true)
    }
}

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
            CountLine(text: text, max: max)
        }
    }
}
