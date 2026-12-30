import SwiftUI

/// One answer of an invitation or a booking (when, where, what they receive, what
/// they create), as the web's FactTile (user decision 2026-12-30).
public struct Fact: Identifiable {
    public let id: String
    let systemImage: String
    let value: String
    let detail: String?
    let action: AnyView?

    /// `label` names it: "You receive". `action`: a small button at its foot.
    public init(_ label: String, systemImage: String, value: String, detail: String? = nil, action: AnyView? = nil) {
        id = label
        self.systemImage = systemImage
        self.value = value
        self.detail = detail
        self.action = action
    }
}

/// Two beside each other, as high as the higher one; the last of an odd number has the whole width.
public struct FactTiles: View {
    @Environment(\.theme) private var theme
    private let facts: [Fact]

    public init(_ facts: [Fact]) { self.facts = facts }

    public var body: some View {
        VStack(spacing: 10) {
            ForEach(Array(stride(from: 0, to: facts.count, by: 2)), id: \.self) { at in
                HStack(alignment: .top, spacing: 10) {
                    ForEach(facts[at ..< min(at + 2, facts.count)]) { tile($0) }
                }
                .fixedSize(horizontal: false, vertical: true)
            }
        }
    }

    private func tile(_ fact: Fact) -> some View {
        VStack(alignment: .leading, spacing: 0) {
            HStack(spacing: 7) {
                Image(systemName: fact.systemImage).font(.system(size: 13, weight: .medium)).foregroundStyle(theme.accent).accessibilityHidden(true)
                Text(fact.id).controlLabel(size: 10).foregroundStyle(theme.fgMuted).lineLimit(1).minimumScaleFactor(0.8)
            }
            Text(fact.value).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg).padding(.top, 10)
            if let detail = fact.detail { Text(detail).font(.subheadline).foregroundStyle(theme.fgMuted).padding(.top, 3) }
            if let action = fact.action {
                Spacer(minLength: 8)
                action
            }
        }
        .multilineTextAlignment(.leading)
        .padding(16)
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .topLeading)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        .accessibilityElement(children: fact.action == nil ? .combine : .contain)
    }
}

/// The smaller things, one line each on one surface; what has more to say unfolds in place.
public struct FoldRows: View {
    public struct Row: Identifiable {
        public let id: String
        let value: String?
        let text: String?

        /// `value`: the short answer at the end of the line; `text`: what unfolds below it.
        public init(_ title: String, value: String? = nil, text: String? = nil) {
            id = title
            self.value = value
            self.text = text
        }
    }

    @Environment(\.theme) private var theme
    private let rows: [Row]
    @State private var open: Set<String> = []

    public init(_ rows: [Row]) { self.rows = rows }

    public var body: some View {
        if !rows.isEmpty {
            VStack(spacing: 0) {
                ForEach(rows) { row in
                    if row.id != rows.first?.id { theme.border.frame(height: 1) }
                    if let text = row.text {
                        Button { withAnimation(.snappy(duration: 0.25)) { open.formSymmetricDifference([row.id]) } } label: { line(row) }
                            .buttonStyle(.plain)
                            .accessibilityValue(open.contains(row.id) ? "Open" : "Closed")
                        if open.contains(row.id) {
                            Text(text)
                                .foregroundStyle(theme.fgMuted)
                                .frame(maxWidth: .infinity, alignment: .leading)
                                .padding(.bottom, 16)
                                .transition(.opacity)
                        }
                    } else {
                        line(row).accessibilityElement(children: .combine)
                    }
                }
            }
            .padding(.horizontal, 16)
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        }
    }

    private func line(_ row: Row) -> some View {
        HStack(spacing: 12) {
            Text(row.id).foregroundStyle(theme.fg)
            Spacer(minLength: 8)
            if let value = row.value { Text(value).font(.subheadline).foregroundStyle(theme.fgMuted).multilineTextAlignment(.trailing) }
            if row.text != nil {
                Image(systemName: "chevron.down")
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(theme.fgMuted)
                    .rotationEffect(.degrees(open.contains(row.id) ? 180 : 0))
                    .accessibilityHidden(true)
            }
        }
        .frame(minHeight: 54)
        .contentShape(Rectangle())
    }
}

/// A message that stays, as a card in the colour of what it says (user decision
/// 2026-12-30), the web's Banner. `notice`: good news, in our own lime whatever the
/// accent. `warning`, orange: something to answer or to know before going on.
/// `neutral`, grey: how it is. Red is for errors (`FormMessage`).
public struct Notice: View {
    public enum Tone: Sendable { case notice, warning, neutral }

    @Environment(\.theme) private var theme
    private let title: String?
    private let text: String
    private let tone: Tone

    public init(_ text: String, title: String? = nil, tone: Tone) {
        self.text = text
        self.title = title
        self.tone = tone
    }

    private var ink: Color {
        switch tone {
        case .notice: return theme.noticeInk
        case .warning: return theme.warning
        case .neutral: return theme.fgMuted
        }
    }

    private var ground: Color {
        switch tone {
        case .notice: return theme.noticeSoft
        case .warning: return theme.warning.opacity(0.14)
        case .neutral: return theme.surfaceRaised
        }
    }

    public var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            if let title { Text(title).font(.headline) }
            Text(text).font(.subheadline.weight(title == nil ? .medium : .regular))
        }
        .foregroundStyle(ink)
        .multilineTextAlignment(.leading)
        .padding(.horizontal, 16)
        .padding(.vertical, 14)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(ground, in: TokenShape(theme.radius.lg))
        .accessibilityElement(children: .combine)
    }
}

/// A question that waits for an answer: a card with a breath of orange and an orange
/// edge (user decision 2026-12-30), its buttons on it.
public struct AskCard<Content: View>: View {
    @Environment(\.theme) private var theme
    private let title: String
    private let text: String
    private let content: AnyView

    public init(_ title: String, _ text: String = "", @ViewBuilder content: () -> Content) {
        self.title = title
        self.text = text
        self.content = content().boxed()
    }

    public var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(title).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
            if !text.isEmpty { Text(text).font(.subheadline).foregroundStyle(theme.fgMuted) }
            content
        }
        .padding(16)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(theme.warning.opacity(0.14), in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.warning.opacity(0.4), lineWidth: 1) }
    }
}
