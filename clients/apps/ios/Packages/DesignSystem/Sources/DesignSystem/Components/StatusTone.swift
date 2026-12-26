import SwiftUI

/// How a booking or an invitation stands, in colour on glass (user decision
/// 2026-12-26): waiting, on, done, off; over is plain.
public enum StatusTone: Sendable {
    case warning, accent, positive, negative, neutral

    func color(_ theme: Theme) -> Color {
        switch self {
        case .warning: return theme.warning
        case .accent: return theme.accent
        case .positive: return theme.positive
        case .negative: return theme.negative
        case .neutral: return theme.fg
        }
    }
}

extension View {
    /// The words and the edge in the tone's colour, on glass with a breath of it.
    /// `onPhoto`: dark enough to be read on any picture.
    func statusGlass(_ tone: StatusTone, theme: Theme, onPhoto: Bool) -> some View {
        let color: Color = tone.color(onPhoto ? theme.dark : theme)
        let plain: Bool = tone == .neutral
        let tint: Color = onPhoto ? Color.black.opacity(0.4) : color.opacity(plain ? 0.04 : 0.12)
        let edge: Color = color.opacity(plain ? 0.15 : 0.5)
        let shape = TokenShape(theme.radius.pill)
        return self
            .foregroundStyle(color)
            .glassSurface(shape, tint: tint)
            .overlay { shape.strokeBorder(edge, lineWidth: 1) }
    }
}
