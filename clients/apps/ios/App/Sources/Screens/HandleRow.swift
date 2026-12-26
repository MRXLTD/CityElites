import DesignSystem
import SwiftUI

/// One platform as a row (user decision 2026-12-18): its logo, "@", the handle and
/// a round button. Not added yet: greyed, an accent "+" (focus the field, or save
/// what was typed). Added: a muted "−" that removes it.
struct HandleRow: View {
    @Environment(\.theme) private var theme
    let platform: String
    @Binding var handle: String
    /// As it is saved; empty while it isn't added.
    let saved: String
    let busy: Bool
    /// Saves all the rows as they stand.
    let save: () -> Void
    @FocusState private var focused: Bool

    private var isSaved: Bool { !saved.isEmpty && handle == saved }
    private var isLit: Bool { !saved.isEmpty || !handle.isEmpty }

    var body: some View {
        HStack(spacing: 8) {
            Image("Platform-\(platform)")
                .renderingMode(.template)
                .resizable()
                .scaledToFit()
                .frame(width: 20, height: 20)
                .foregroundStyle(isLit ? theme.fg : theme.fgSubtle)
            Text("@").foregroundStyle(theme.fgMuted)
            TextField(Platform.name(platform), text: Binding(
                get: { handle },
                set: { handle = $0.replacingOccurrences(of: "@", with: "").trimmingCharacters(in: .whitespaces) }
            ))
            .textInputAutocapitalization(.never)
            .autocorrectionDisabled()
            .focused($focused)
            .submitLabel(.done)
            .onSubmit { if !handle.isEmpty, !isSaved { save() } }
            .accessibilityLabel("\(Platform.name(platform)) handle")
            Button(action: press) {
                Image(systemName: isSaved ? "minus" : "plus")
                    .font(.system(size: 15, weight: .semibold))
                    .foregroundStyle(isSaved ? theme.fgMuted : theme.actionFg)
                    .frame(width: 34, height: 34)
                    .background(isSaved ? theme.surfaceRaised : theme.action, in: Circle())
            }
            .buttonStyle(.plain)
            .disabled(busy)
            .accessibilityLabel(isSaved ? "Remove \(Platform.name(platform))" : "Add \(Platform.name(platform))")
        }
    }

    private func press() {
        if isSaved {
            handle = ""
            save()
        } else if handle.isEmpty {
            focused = true
        } else {
            focused = false
            save()
        }
    }
}
