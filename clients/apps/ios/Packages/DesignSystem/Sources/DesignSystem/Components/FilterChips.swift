import SwiftUI

/// One of several, as a row of pills as high as the tabs, to swipe along (the
/// Inbox, Discover; user decision 2026-12-30).
public struct FilterChips<Value: Hashable, Before: View>: View {
    @Environment(\.theme) private var theme
    private let label: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]
    private let before: Before

    /// `label` names the row; `before` stands in front of the pills in the same row.
    public init(_ label: String, selection: Binding<Value>, options: [(value: Value, label: String)], @ViewBuilder before: () -> Before) {
        self.label = label
        _selection = selection
        self.options = options
        self.before = before()
    }

    public var body: some View {
        ScrollViewReader { reader in
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(spacing: 8) {
                    before
                    ForEach(options, id: \.value) { option in chip(option).id(option.value) }
                }
            }
            .contentMargins(.horizontal, 20, for: .scrollContent)
            .scrollClipDisabled()
            // The chosen one stays in sight.
            .onChange(of: selection) { withAnimation(.snappy) { reader.scrollTo(selection) } }
        }
        .sensoryFeedback(.selection, trigger: selection)
        .accessibilityElement(children: .contain)
        .accessibilityLabel(label)
    }

    private func chip(_ option: (value: Value, label: String)) -> some View {
        let on: Bool = option.value == selection
        return Button { selection = option.value } label: {
            Text(option.label)
                .controlLabel(size: 11)
                .lineLimit(1)
                .padding(.horizontal, 16)
                .frame(height: 32)
                .foregroundStyle(on ? theme.actionFg : theme.fg)
                .background(on ? theme.action : theme.surface, in: Capsule())
                .overlay { if !on { Capsule().strokeBorder(theme.border, lineWidth: 1) } }
                // The tap area stays at least 44pt.
                .padding(.vertical, 6)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(on ? .isSelected : [])
    }
}

public extension FilterChips where Before == EmptyView {
    init(_ label: String, selection: Binding<Value>, options: [(value: Value, label: String)]) {
        self.init(label, selection: selection, options: options) { EmptyView() }
    }
}

/// One of a few, as a white pill that says which and opens a small menu (the
/// order in Discover).
public struct ChipMenu<Value: Hashable>: View {
    @Environment(\.theme) private var theme
    private let label: String
    @Binding private var selection: Value
    private let options: [(value: Value, label: String)]

    public init(_ label: String, selection: Binding<Value>, options: [(value: Value, label: String)]) {
        self.label = label
        _selection = selection
        self.options = options
    }

    public var body: some View {
        Menu {
            Picker(label, selection: $selection) {
                ForEach(options, id: \.value) { Text($0.label).tag($0.value) }
            }
        } label: {
            HStack(spacing: 6) {
                Text(chosen).controlLabel(size: 11).lineLimit(1)
                Image(systemName: "chevron.down").font(.system(size: 9, weight: .bold))
            }
            .padding(.leading, 16)
            .padding(.trailing, 12)
            .frame(height: 32)
            .foregroundStyle(theme.bg)
            .background(theme.fg, in: Capsule())
            .padding(.vertical, 6)
            .contentShape(Rectangle())
        }
        .accessibilityLabel(label)
        .accessibilityValue(chosen)
    }

    private var chosen: String { options.first { $0.value == selection }?.label ?? "" }
}

/// A page of the tab bar with one list and pills below its title that choose what
/// it shows (the Inbox). Title and pills stay as it scrolls, the title gets smaller.
public struct ChipsPage<Chips: View, Content: View>: View {
    @State private var depths = ScrollDepths()
    private let title: String
    private let chips: Chips
    private let content: Content

    /// `content` is the scroll view.
    public init(_ title: String, @ViewBuilder chips: () -> Chips, @ViewBuilder content: () -> Content) {
        self.title = title
        self.chips = chips()
        self.content = content()
    }

    public var body: some View {
        content
            .passesBehindHeader { depths.report($0) }
            .safeAreaInset(edge: .top, spacing: 0) {
                ShrinkingHeader(depths: depths, less: HeaderTitle<EmptyView>.less) { small in
                    VStack(spacing: 0) {
                        HeaderTitle(title, small: small) { EmptyView() }
                        chips
                            .scaleEffect(1 - 0.06 * small, anchor: .top)
                            .padding(.top, -6)
                            .padding(.bottom, 2)
                    }
                }
            }
    }
}
