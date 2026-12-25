import SwiftUI

/// The header every tab shares: the page's title in the large face and, on the
/// same line, its button. `small`, 0 to 1: over a list with tabs it gets lower as
/// the page scrolls, its title and button smaller (user decision 2026-12-24).
struct HeaderTitle<Trailing: View>: View {
    @Environment(\.theme) private var theme
    /// As tall as a round button, with or without one: every tab's title sits at the same height. Larger text makes it taller.
    @ScaledMetric(relativeTo: .largeTitle) private var line: CGFloat = 48
    private let title: String
    private let small: CGFloat
    private let trailing: Trailing

    /// By how much it gets lower.
    static var less: CGFloat { 20 }

    init(_ title: String, small: CGFloat, @ViewBuilder trailing: () -> Trailing) {
        self.title = title
        self.small = small
        self.trailing = trailing()
    }

    var body: some View {
        HStack(spacing: 12) {
            Text(title)
                .displayFont(34, relativeTo: .largeTitle)
                .foregroundStyle(theme.fg)
                .lineLimit(1)
                .minimumScaleFactor(0.6)
                .contentTransition(.opacity)
                .animation(.easeInOut(duration: 0.2), value: title)
                .accessibilityAddTraits(.isHeader)
                .accessibilityIdentifier("page-title")
                // Drawn smaller, not set smaller: a changing font size trembles.
                .scaleEffect(1 - 0.38 * small, anchor: .leading)
            Spacer(minLength: 0)
            trailing
                .scaleEffect(1 - 0.14 * small, anchor: .trailing)
        }
        .frame(height: max(48, line) - 8 * small)
        .padding(.horizontal, 20)
        .padding(.top, 8 - 4 * small)
        .padding(.bottom, 14 - 8 * small)
    }
}

/// A header that gets smaller as its page moves up behind it, and larger again
/// on the way back. The page never notices: what the header loses in height it
/// keeps as empty room below, which lets taps through. `less` is that height
/// at its smallest; `bar` draws the header at any size between 0 and 1.
struct ShrinkingHeader<Bar: View>: View {
    @Environment(\.accessibilityReduceMotion) private var calm
    let depths: ScrollDepths
    var page: AnyHashable = 0
    let less: CGFloat
    @ViewBuilder let bar: (CGFloat) -> Bar

    var body: some View {
        let part: CGFloat = depths.small(page)
        let small: CGFloat = calm ? part.rounded() : part
        bar(small)
            // A tap on it never reaches the rows passing behind it: they are
            // covered by something that is there to touch, though not to see.
            // (Never by a tap gesture of its own: the button lost its taps to it.)
            .background {
                Color.black.opacity(0.001)
                    .ignoresSafeArea(.container, edges: .top)
                    .accessibilityHidden(true)
            }
            .padding(.bottom, less * small)
            // The glass keeps its size and moves up: a new size would set its blur up anew on every frame.
            .background { FollowingGlass(depths: depths, page: page).offset(y: -less * small) }
            .animation(.easeOut(duration: 0.2), value: page)
    }
}

/// A page of the tab bar whose title is its first line, with the page's button
/// beside it, and scrolls away with the rest (Home, a brand's Desk; user decision
/// 2026-12-25). `content`: what stands below, laid out by the page itself.
public struct HeaderPage<Trailing: View, Content: View>: View {
    private let title: String
    private let trailing: Trailing
    private let content: Content

    public init(_ title: String, @ViewBuilder trailing: () -> Trailing, @ViewBuilder content: () -> Content) {
        self.title = title
        self.trailing = trailing()
        self.content = content()
    }

    public var body: some View {
        PageScrollView {
            VStack(spacing: 0) {
                HeaderTitle(title, small: 0) { trailing }
                content
            }
        }
        .topGlass()
    }
}
