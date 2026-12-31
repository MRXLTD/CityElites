import DesignSystem
import SwiftUI

/// In place of a profile that is there but not to be seen now: blocked, paused, suspended, cancelled
/// or waiting for our approval, and never why (user decision 2026-12-31; the web's HiddenProfile).
/// Behind the notice the shape of a profile, dim and very blurry, nobody's in particular.
struct HiddenProfile: View {
    @Environment(\.theme) private var theme

    var body: some View {
        ZStack {
            anybody
                .blur(radius: 18)
                .opacity(0.4)
                .accessibilityHidden(true)
                .allowsHitTesting(false)
            Text(tr("This profile is currently not available"))
                .displayFont(22, relativeTo: .title2)
                .foregroundStyle(theme.fg)
                .multilineTextAlignment(.center)
                .accessibilityAddTraits(.isHeader)
                .padding(28)
                .frame(maxWidth: 380)
                .background(theme.surface.opacity(0.85), in: .rect(cornerRadius: 28))
                .overlay { RoundedRectangle(cornerRadius: 28).strokeBorder(theme.border) }
                .padding(20)
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .clipped()
    }

    private var anybody: some View {
        VStack(alignment: .leading, spacing: 20) {
            Rectangle().fill(theme.fgSubtle).frame(height: 340)
            VStack(alignment: .leading, spacing: 18) {
                Capsule().fill(theme.fg).frame(width: 230, height: 38)
                Capsule().fill(theme.fgMuted).frame(width: 150, height: 14)
                HStack(spacing: 36) {
                    ForEach(0..<3, id: \.self) { _ in Capsule().fill(theme.fgMuted).frame(width: 70, height: 32) }
                }
                HStack(spacing: 14) {
                    ForEach(0..<2, id: \.self) { _ in RoundedRectangle(cornerRadius: 24).fill(theme.fgSubtle).frame(height: 170) }
                }
            }
            .padding(.horizontal, 20)
            Spacer(minLength: 0)
        }
    }
}
