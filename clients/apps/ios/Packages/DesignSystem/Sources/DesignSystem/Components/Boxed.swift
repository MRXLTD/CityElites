import SwiftUI

public extension View {
    /// The view with its type hidden. SwiftUI walks a view's whole type on the main
    /// thread, whose stack is 1 MB on a phone and 8 MB in the simulator: where many
    /// screens meet (the first screen, the tabs, the pages of a stack) each is boxed.
    func boxed() -> AnyView { AnyView(self) }
}

/// One section of a long page, made in a stack frame of its own that is gone before the
/// next section begins; the page itself holds only the box. (Not inlinable: a page that
/// makes all its sections in one frame took 100 KB, and there are 1024 in all.)
@MainActor @inline(never)
public func part<Content: View>(@ViewBuilder _ make: () -> Content) -> AnyView { AnyView(make()) }
