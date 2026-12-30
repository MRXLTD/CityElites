import SwiftUI

/// How a booking or an invitation stands, in colour on glass (user decisions
/// 2026-12-26 and 30): waiting orange, agreed white (`bright`), on its way in the
/// accent, done green, off red; over is faded.
public enum StatusTone: Sendable {
    case warning, bright, accent, positive, negative, neutral
    /// Our own lime, whatever accent the member chose.
    case brand

    func color(_ theme: Theme) -> Color {
        switch self {
        case .warning: return theme.warning
        case .accent: return theme.accent
        case .positive: return theme.positive
        case .negative: return theme.negative
        case .bright: return theme.fg
        case .neutral: return theme.fg.opacity(0.65)
        case .brand: return theme.brand
        }
    }
}

extension View {
    /// The words and the edge in the tone's colour, on glass with a breath of it.
    /// `onPhoto`: dark enough to be read on any picture.
    func statusGlass(_ tone: StatusTone, theme: Theme, onPhoto: Bool) -> some View {
        let color: Color = tone.color(onPhoto ? theme.dark : theme)
        let plain: Bool = tone == .neutral
        // Lime words are black on white: the glass and its edge keep the lime.
        let light: Color = tone == .accent && !onPhoto ? theme.action : color
        let tint: Color = onPhoto ? Color.black.opacity(0.4) : light.opacity(plain ? 0.04 : 0.12)
        let edge: Color = light.opacity(plain ? 0.2 : tone == .bright ? 0.9 : 0.5)
        let shape = TokenShape(theme.radius.pill)
        return self
            .foregroundStyle(color)
            .glassSurface(shape, tint: tint)
            .overlay { shape.strokeBorder(edge, lineWidth: 1) }
    }
}
