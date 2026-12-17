import SwiftUI

/// Glass, by iOS version (user decision 2026-12-17): Apple's Liquid Glass on
/// iOS 26 and later, frosted glass (blur material + the theme's tint) before.
/// Screens never check the iOS version themselves; they use these.
public extension View {
    /// A glass surface in the given shape, e.g. a toast, a tag over a photo, a round button.
    @ViewBuilder
    func glassSurface<S: InsettableShape>(_ shape: S, tint: Color? = nil, interactive: Bool = false) -> some View {
        if #available(iOS 26.0, *) {
            self.glassEffect(Glass.regular.tint(tint).interactive(interactive), in: shape)
        } else {
            self.modifier(FrostedGlass(shape: shape, tint: tint))
        }
    }

    /// The bottom tab bar's look on iOS 17–25: always frosted, never clear.
    /// On iOS 26 and later the system's Liquid Glass bar is left as it is.
    /// Apply to each tab's content, as SwiftUI requires.
    @ViewBuilder
    func frostedTabBar() -> some View {
        if #available(iOS 26.0, *) {
            self
        } else {
            self
                .toolbarBackground(.visible, for: .tabBar)
                .toolbarBackground(.ultraThinMaterial, for: .tabBar)
        }
    }
}

private struct FrostedGlass<S: InsettableShape>: ViewModifier {
    @Environment(\.theme) private var theme
    let shape: S
    let tint: Color?

    func body(content: Content) -> some View {
        content
            .background {
                ZStack {
                    shape.fill(.ultraThinMaterial)
                    shape.fill(tint ?? theme.surfaceGlass.opacity(0.35))
                }
            }
            .overlay {
                shape.strokeBorder(theme.border, lineWidth: 0.5)
            }
    }
}
