import Observation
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

// MARK: - Headers

/// The glass a header stands on (user decision 2026-12-24: a page passes behind
/// its header, blurred, and is never cut off at its edge): Apple's blur with
/// the theme's bar tint, up to the top of the screen, its lower edge soft.
/// (iOS 26's own fade follows the photo beneath it, not the theme.)
///
/// `depth`: 0 at the top of the page, where there is nothing to blur, to 1.
public struct HeaderGlass: View {
    @Environment(\.theme) private var theme
    private let depth: Double

    public init(depth: Double = 1) {
        self.depth = depth
    }

    public var body: some View {
        // How far the glass fades out below the header.
        let edge: CGFloat = 18
        Rectangle()
            .fill(.ultraThinMaterial)
            .overlay(theme.surfaceBar)
            .mask {
                VStack(spacing: 0) {
                    Color.black
                    LinearGradient(colors: [.black, .clear], startPoint: .top, endPoint: .bottom).frame(height: edge)
                }
                .opacity(depth)
            }
            .padding(.bottom, -edge)
            .ignoresSafeArea(.container, edges: .top)
            .allowsHitTesting(false)
            .accessibilityHidden(true)
    }
}

/// How far each page under a header has moved up behind it, 0 to 1. An object
/// of its own, read by the glass alone: scrolling never redraws the page.
@MainActor
@Observable
final class ScrollDepths {
    private var values: [AnyHashable: Double] = [:]

    subscript(page: AnyHashable) -> Double {
        get { values[page] ?? 0 }
        set { if values[page] != newValue { values[page] = newValue } }
    }
}

/// The header's glass for the open page.
struct FollowingGlass: View {
    let depths: ScrollDepths
    var page: AnyHashable = 0

    var body: some View {
        HeaderGlass(depth: depths[page])
            .animation(.easeOut(duration: 0.2), value: page)
    }
}

public extension View {
    /// Glass from the top of the screen down to where the page starts: behind
    /// the clock, and behind the system's bar on a page that has one. Apply it
    /// to the page's scroll view.
    func topGlass() -> some View {
        modifier(TopGlass())
    }
}

private struct TopGlass: ViewModifier {
    @State private var depths = ScrollDepths()

    func body(content: Content) -> some View {
        content
            .passesBehindHeader { depths[0] = $0 }
            .overlay(alignment: .top) { FollowingGlass(depths: depths).frame(height: 0) }
    }
}

extension View {
    /// For the scroll view of a page under our glass: reports how far it has
    /// moved up behind it, and leaves out iOS 26's own fade.
    func passesBehindHeader(_ report: @escaping (Double) -> Void) -> some View {
        reportsDepth(report).withoutSystemFade()
    }

    @ViewBuilder
    private func reportsDepth(_ report: @escaping (Double) -> Void) -> some View {
        if #available(iOS 18.0, *) {
            onScrollGeometryChange(for: Double.self) { scroll in
                let moved: CGFloat = scroll.contentOffset.y + scroll.contentInsets.top
                let part: CGFloat = moved / 20
                return Double(min(max(part, 0), 1))
            } action: { _, depth in
                report(depth)
            }
        } else {
            // iOS 17 does not tell: the glass is always there.
            onAppear { report(1) }
        }
    }

    @ViewBuilder
    private func withoutSystemFade() -> some View {
        if #available(iOS 26.0, *) {
            scrollEdgeEffectHidden(true, for: .top)
        } else {
            self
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
