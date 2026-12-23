import SwiftUI

/// Lists that page sideways under a title and a `TabSlider`, which both stay
/// put: a swipe on a list opens the next one, and the slider and the title
/// follow (Bookings, a brand's Requests and Invitations, the Inbox; user
/// decisions 2026-12-23). `trailing` is a button beside the title.
///
/// `page` also gets the height of the tab bar below: the lists run under it, so
/// each keeps its last row clear of it by that much. Nothing in a page may
/// swipe sideways itself (a card's photos), or it takes the swipe.
public struct TabPages<Value: Hashable, Page: View, Trailing: View>: View {
    @Environment(\.theme) private var theme
    private let label: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]
    private let title: String
    private let trailing: Trailing
    private let page: (Value, CGFloat) -> Page

    /// `label` names the slider for VoiceOver; `title` is the open list's own.
    public init(
        _ label: String,
        title: String,
        selection: Binding<Value>,
        options: [(value: Value, label: String)],
        @ViewBuilder trailing: () -> Trailing,
        @ViewBuilder page: @escaping (Value, CGFloat) -> Page
    ) {
        self.label = label
        self.title = title
        _selection = selection
        self.options = options
        self.trailing = trailing()
        self.page = page
    }

    public var body: some View {
        GeometryReader { geo in
            VStack(spacing: 0) {
                HStack(spacing: 12) {
                    Text(title)
                        .displayFont(34, relativeTo: .largeTitle)
                        .foregroundStyle(theme.fg)
                        .lineLimit(1)
                        .minimumScaleFactor(0.7)
                        .contentTransition(.opacity)
                        .animation(.easeInOut(duration: 0.2), value: title)
                        .accessibilityAddTraits(.isHeader)
                        .accessibilityIdentifier("page-title")
                    Spacer(minLength: 0)
                    trailing
                }
                .frame(minHeight: 44)
                .padding(.horizontal, 20)
                .padding(.top, 8)
                .padding(.bottom, 14)

                TabSlider(
                    label,
                    selection: Binding(get: { selection }, set: { new in withAnimation(.snappy) { selection = new } }),
                    options: options
                )
                .padding(.horizontal, 20)
                .padding(.bottom, 12)

                TabView(selection: $selection) {
                    ForEach(options.map(\.value), id: \.self) { value in
                        page(value, geo.safeAreaInsets.bottom)
                            .accessibilityHidden(value != selection)
                            .tag(value)
                    }
                }
                .tabViewStyle(.page(indexDisplayMode: .never))
                .ignoresSafeArea(.container, edges: .bottom)
            }
        }
    }
}

public extension TabPages where Trailing == EmptyView {
    /// Without a button beside the title.
    init(
        _ label: String,
        title: String,
        selection: Binding<Value>,
        options: [(value: Value, label: String)],
        @ViewBuilder page: @escaping (Value, CGFloat) -> Page
    ) {
        self.init(label, title: title, selection: selection, options: options, trailing: { EmptyView() }, page: page)
    }
}
