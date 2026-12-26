import DesignSystem
import SwiftUI

/// Two parts of one page side by side, below a slider as wide as the page:
/// a tap on it or a swipe anywhere below changes over (user decision
/// 2026-12-26). As tall as the part that is open, so nothing empty follows
/// the shorter one. iOS's own paging, never a drag gesture.
struct SwipePages<Value: Hashable>: View {
    private let title: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]
    private let width: CGFloat
    private let page: (Value) -> AnyView
    @State private var shown: Value?
    @State private var heights: [Value: CGFloat] = [:]

    init(_ title: String, selection: Binding<Value>, options: [(value: Value, label: String)], width: CGFloat, page: @escaping (Value) -> AnyView) {
        self.title = title
        _selection = selection
        self.options = options
        self.width = width
        self.page = page
        _shown = State(initialValue: selection.wrappedValue)
    }

    var body: some View {
        VStack(spacing: 22) {
            TabSlider(title, selection: $selection, options: options)
                .padding(.horizontal, 20)
            pages
        }
        .onChange(of: selection) { if shown != selection { withAnimation(.smooth(duration: 0.35)) { shown = selection } } }
        .onChange(of: shown) { if let shown, shown != selection { selection = shown } }
        // The pages stand where they should once they know how wide they are.
        .onChange(of: width, initial: true) {
            guard width > 0, selection != options.first?.value else { return }
            let open: Value = selection
            shown = nil
            Task { shown = open }
        }
    }

    private var pages: some View {
        ScrollView(.horizontal) {
            HStack(alignment: .top, spacing: 0) {
                ForEach(options, id: \.value) { option in
                    page(option.value)
                        .padding(.horizontal, 20)
                        .frame(width: width, alignment: .top)
                        .fixedSize(horizontal: false, vertical: true)
                        .onGeometryChange(for: CGFloat.self) { $0.size.height } action: { heights[option.value] = $0 }
                        .accessibilityHidden(option.value != selection)
                        .id(option.value)
                }
            }
            .scrollTargetLayout()
        }
        .scrollTargetBehavior(.paging)
        .scrollPosition(id: $shown)
        .scrollIndicators(.hidden)
        .frame(height: heights[selection], alignment: .top)
        .animation(.smooth(duration: 0.3), value: selection)
    }
}
