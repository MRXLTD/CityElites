import SwiftUI

/// A vertical ScrollView for whole pages: use it instead of `ScrollView { }`.
///
/// Why (crash reports, builds 10 to 38): SwiftUI keeps a page's layout as one
/// value and copies a ScrollView's whole content on the main thread's stack
/// while it lays the page out (`SystemScrollViewContainer.adjustedContent`).
/// A long page built inline (booking, invitation, profile, account…) is a
/// value big enough that a push overflows the stack: EXC_BAD_ACCESS in
/// `___chkstk_darwin`, the app closes. Here the content is kept boxed, so the
/// scroll view holds one reference. Scroll modifiers (refreshable, keyboard
/// dismissal, default anchor, ScrollViewReader ids) pass through unchanged.
public struct PageScrollView: View {
    private let content: AnyView

    public init<Content: View>(@ViewBuilder content: () -> Content) {
        self.content = AnyView(content())
    }

    public var body: some View {
        ScrollView { content }
    }
}
