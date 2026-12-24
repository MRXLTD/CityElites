import SwiftUI

/// The header every tab shares: the page's title in the large face and, on the
/// same line, its button.
struct HeaderTitle<Trailing: View>: View {
    @Environment(\.theme) private var theme
    private let title: String
    private let trailing: Trailing

    init(_ title: String, @ViewBuilder trailing: () -> Trailing) {
        self.title = title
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
            Spacer(minLength: 0)
            trailing
        }
        // As tall as a round button, with or without one: every tab's title sits at the same height.
        .frame(minHeight: 48)
        .padding(.horizontal, 20)
        .padding(.top, 8)
        .padding(.bottom, 14)
    }
}

/// A page under a header that stays: its title and, on the same line, its
/// button (Home, a brand's Desk; user decision 2026-12-24). `content` is the
/// page's scroll view, which passes behind the header.
public struct HeaderPage<Trailing: View, Content: View>: View {
    @State private var depths = ScrollDepths()
    private let title: String
    private let trailing: Trailing
    private let content: Content

    public init(_ title: String, @ViewBuilder trailing: () -> Trailing, @ViewBuilder content: () -> Content) {
        self.title = title
        self.trailing = trailing()
        self.content = content()
    }

    public var body: some View {
        content
            .passesBehindHeader { depths[0] = $0 }
            .safeAreaInset(edge: .top, spacing: 0) {
                HeaderTitle(title) { trailing }
                    .standsOnGlass(depths)
            }
    }
}

extension View {
    /// A header's glass. A tap on it never reaches the rows passing behind it:
    /// they are covered by something that is there to touch, though not to see.
    /// (Never by a tap gesture of its own: the header's button lost its taps to it.)
    func standsOnGlass(_ depths: ScrollDepths, page: AnyHashable = 0) -> some View {
        background {
            ZStack {
                FollowingGlass(depths: depths, page: page)
                Color.black.opacity(0.001)
                    .accessibilityHidden(true)
            }
        }
    }
}

/// The title of a page opened from another one, in the tabs' large face and on
/// one line with Back and the page's button (Member Support; user decision 2026-12-24).
public struct LargeBarTitle: ToolbarContent {
    private let title: String

    public init(_ title: String) {
        self.title = title
    }

    public var body: some ToolbarContent {
        ToolbarItem(placement: .principal) { BarTitle(title: title) }
    }
}

private struct BarTitle: View {
    @Environment(\.theme) private var theme
    let title: String

    var body: some View {
        Text(title)
            .displayFont(28, relativeTo: .title)
            .foregroundStyle(theme.fg)
            .lineLimit(1)
            .minimumScaleFactor(0.7)
            .frame(maxWidth: .infinity, alignment: .leading)
            .accessibilityAddTraits(.isHeader)
            .accessibilityIdentifier("page-title")
    }
}
