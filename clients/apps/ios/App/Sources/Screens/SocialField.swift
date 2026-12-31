import DesignSystem
import SwiftUI

/// One platform's username: its logo, "@" and the name; empty = none (user
/// decision 2026-12-30: no plus and minus).
struct SocialField: View {
    @Environment(\.theme) private var theme
    let platform: String
    @Binding var handle: String

    var body: some View {
        HStack(spacing: 8) {
            Image("Platform-\(platform)")
                .renderingMode(.template)
                .resizable()
                .scaledToFit()
                .frame(width: 20, height: 20)
                .foregroundStyle(handle.isEmpty ? theme.fgSubtle : theme.fg)
                .accessibilityHidden(true)
            Text("@").foregroundStyle(handle.isEmpty ? theme.fgSubtle : theme.fgMuted).accessibilityHidden(true)
            TextField(Platform.name(platform), text: Binding(
                get: { handle },
                set: { handle = $0.replacingOccurrences(of: "@", with: "").trimmingCharacters(in: .whitespaces) }
            ))
            .textInputAutocapitalization(.never)
            .autocorrectionDisabled()
            .keyboardType(.asciiCapable)
            .submitLabel(.done)
            .accessibilityLabel(tr("\(Platform.name(platform)) handle"))
        }
    }
}
