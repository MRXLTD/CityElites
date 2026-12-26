import DesignSystem
import SwiftUI

/// A short text with room for so many letters: it says how many are left to
/// use, and saves itself when it is left (user decision 2026-12-26).
struct CountedField: View {
    @Environment(\.theme) private var theme
    let label: String
    let saved: String
    let max: Int
    /// A few lines, or one that wraps.
    var lines: ClosedRange<Int> = 1 ... 3
    /// One line stays one line: the keyboard's return leaves it.
    var isLine = true
    let save: (String) async throws -> Void

    @Environment(Session.self) private var session
    @State private var text = ""
    @State private var said: String?
    @State private var failure: String?
    @FocusState private var focused: Bool

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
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
            HStack {
                if let failure {
                    Text(failure).foregroundStyle(theme.negative)
                } else if let said {
                    Text(said).foregroundStyle(theme.accent)
                }
                Spacer(minLength: 8)
                Text("\(text.count) / \(max)").monospacedDigit().foregroundStyle(theme.fgSubtle)
                    .accessibilityLabel("\(text.count) of \(max) characters")
            }
            .font(.footnote)
        }
        .onAppear { if !focused { text = saved } }
        .onChange(of: saved) { if !focused { text = saved } }
        .onChange(of: focused) { if !focused { Task { await keep() } } }
        .onDisappear { Task { await keep() } }
    }

    private func keep() async {
        let now = text.trimmingCharacters(in: .whitespacesAndNewlines)
        guard now != saved else { return }
        do {
            try await save(now)
            failure = nil
            said = "Saved"
            try? await Task.sleep(for: .seconds(2.5))
            said = nil
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
