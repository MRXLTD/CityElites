import SwiftUI

/// A `TabSlider` that stays put over its lists, which page sideways: a swipe on
/// a list opens the next one and the slider follows (Bookings, a brand's
/// Requests, the Inbox; user decisions 2026-12-23).
///
/// `page` also gets the height of the tab bar below: the lists run under it, so
/// each keeps its last row clear of it by that much.
public struct TabPages<Value: Hashable, Page: View>: View {
    private let title: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]
    private let page: (Value, CGFloat) -> Page

    public init(
        _ title: String,
        selection: Binding<Value>,
        options: [(value: Value, label: String)],
        @ViewBuilder page: @escaping (Value, CGFloat) -> Page
    ) {
        self.title = title
        _selection = selection
        self.options = options
        self.page = page
    }

    public var body: some View {
        GeometryReader { geo in
            VStack(spacing: 0) {
                TabSlider(
                    title,
                    selection: Binding(get: { selection }, set: { new in withAnimation(.snappy) { selection = new } }),
                    options: options
                )
                .padding(.horizontal, 20)
                // The same top margin as Me (user decision 2026-12-19).
                .padding(.top, 26)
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
