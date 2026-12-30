import SwiftUI
import UIKit

/// Lists that page sideways under a header that stays, a title and a
/// `TabSlider`: a swipe on a list opens the next one, and the slider and the
/// title follow (Bookings, a brand's Requests and Invitations, the Inbox; user
/// decisions 2026-12-23). `trailing` is a button beside the title.
///
/// Each list fills the screen and passes behind the header and the tab bar; it
/// gets their heights as safe area, so its first row starts below the one and
/// its last ends above the other. Nothing in a page may swipe sideways itself
/// (a card's photos), or it takes the swipe.
public struct TabPages<Value: Hashable, Page: View, Trailing: View>: View {
    @State private var depths = ScrollDepths()
    /// The header's height, measured (larger text makes it taller).
    @State private var height: CGFloat = 110
    private let label: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]
    private let counts: [Value: Int]
    private let alerts: Set<Value>
    private let title: String
    private let trailing: Trailing
    private let page: (Value) -> Page

    /// `label` names the slider for VoiceOver; `title` is the open list's own;
    /// `counts` stand in bubbles beside the tabs' names, those of `alerts` red.
    public init(
        _ label: String,
        title: String,
        selection: Binding<Value>,
        options: [(value: Value, label: String)],
        counts: [Value: Int] = [:],
        alerts: Set<Value> = [],
        @ViewBuilder trailing: () -> Trailing,
        @ViewBuilder page: @escaping (Value) -> Page
    ) {
        self.label = label
        self.title = title
        _selection = selection
        self.options = options
        self.counts = counts
        self.alerts = alerts
        self.trailing = trailing()
        self.page = page
    }

    public var body: some View {
        GeometryReader { geo in
            ZStack(alignment: .top) {
                TabView(selection: $selection) {
                    ForEach(options.map(\.value), id: \.self) { value in
                        BetweenBars(top: geo.safeAreaInsets.top + height, bottom: geo.safeAreaInsets.bottom) {
                            page(value).passesBehindHeader { depths.report($0, page: value) }
                        }
                        .background { PagerStaysPut() }
                        .accessibilityHidden(value != selection)
                        .tag(value)
                    }
                }
                .tabViewStyle(.page(indexDisplayMode: .never))
                .ignoresSafeArea(.container, edges: .vertical)

                header
                    // The same whatever the header's own size: it keeps what it loses as room below.
                    .onGeometryChange(for: CGFloat.self) { ($0.size.height * 2).rounded() / 2 } action: { height = $0 }
            }
        }
    }

    /// The title and, below it, the tabs: both stay as the open list scrolls, the
    /// title gets smaller and the tabs a little (user decisions 2026-12-24 and 30).
    private var header: some View {
        ShrinkingHeader(depths: depths, page: selection, less: HeaderTitle<Trailing>.less) { small in
            VStack(spacing: 0) {
                HeaderTitle(title, small: small) { trailing }
                TabSlider(
                    label,
                    selection: Binding(get: { selection }, set: { new in withAnimation(.snappy) { selection = new } }),
                    options: options,
                    counts: counts,
                    alerts: alerts
                )
                .scaleEffect(1 - 0.06 * small, anchor: .top)
                .padding(.horizontal, 20)
                .padding(.bottom, 8)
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
        counts: [Value: Int] = [:],
        alerts: Set<Value> = [],
        @ViewBuilder page: @escaping (Value) -> Page
    ) {
        self.init(label, title: title, selection: selection, options: options, counts: counts, alerts: alerts, trailing: { EmptyView() }, page: page)
    }
}

/// Keeps a page's scroll view clear of the header above and the tab bar below
/// while it passes behind both. The pager may already pass some of the
/// screen's own safe area on to its pages: that part is not added twice.
private struct BetweenBars<Content: View>: View {
    let top: CGFloat
    let bottom: CGFloat
    @ViewBuilder let content: Content

    var body: some View {
        GeometryReader { own in
            content
                .safeAreaPadding(.top, max(0, top - own.safeAreaInsets.top))
                .safeAreaPadding(.bottom, max(0, bottom - own.safeAreaInsets.bottom))
        }
    }
}

/// Put behind a page: the pager around it no longer insets itself for the clock
/// and the tab bar. It is as tall as the screen, so with those insets it could
/// move up and down, and a list opened from the slider landed too high, its
/// first row behind the header. The pages keep clear of the bars themselves.
private struct PagerStaysPut: UIViewRepresentable {
    func makeUIView(context _: Context) -> Finder { Finder() }
    func updateUIView(_ finder: Finder, context _: Context) { finder.settle() }

    final class Finder: UIView {
        override init(frame: CGRect) {
            super.init(frame: frame)
            isUserInteractionEnabled = false
        }

        @available(*, unavailable)
        required init?(coder _: NSCoder) { fatalError("Made in code only") }

        override func didMoveToWindow() {
            super.didMoveToWindow()
            settle()
        }

        /// The first scroll view around a page is the pager.
        func settle() {
            var around: UIView? = superview
            while let view = around {
                if let pager = view as? UIScrollView {
                    if pager.contentInsetAdjustmentBehavior != .never { pager.contentInsetAdjustmentBehavior = .never }
                    return
                }
                around = view.superview
            }
        }
    }
}
