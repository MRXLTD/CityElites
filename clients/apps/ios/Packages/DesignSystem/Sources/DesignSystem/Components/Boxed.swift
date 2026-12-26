import SwiftUI

public extension View {
    /// The view with its type hidden. SwiftUI walks a view's whole type on the main
    /// thread, whose stack is 1 MB on a phone and 8 MB in the simulator: where many
    /// screens meet (the first screen, the tabs, the pages of a stack) each is boxed.
    func boxed() -> AnyView { AnyView(self) }
}
