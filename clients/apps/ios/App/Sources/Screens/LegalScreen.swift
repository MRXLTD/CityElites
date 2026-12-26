import DesignSystem
import SwiftUI

/// The terms or the privacy policy, word for word as on the site.
struct LegalScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let page: LegalPage

    @State private var text: LegalText?
    @State private var failure: String?

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 16) {
                if let text {
                    Text("Version of \(text.day)")
                        .controlLabel(size: 11)
                        .foregroundStyle(theme.accent)
                    ForEach(Array(text.blocks.enumerated()), id: \.offset) { _, block in part(block) }
                } else if let failure {
                    FormMessage(failure)
                } else {
                    ProgressView().frame(maxWidth: .infinity).padding(.top, 60)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(20)
            .padding(.bottom, 24)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(page.title)
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
    }

    @ViewBuilder
    private func part(_ block: LegalText.Block) -> some View {
        switch block.kind {
        case "heading":
            Text(block.text ?? "")
                .displayFont(22, relativeTo: .title3)
                .foregroundStyle(theme.fg)
                .padding(.top, 12)
                .accessibilityAddTraits(.isHeader)
        case "list":
            VStack(alignment: .leading, spacing: 8) {
                ForEach(Array((block.items ?? []).enumerated()), id: \.offset) { _, item in
                    HStack(alignment: .firstTextBaseline, spacing: 10) {
                        Text("•").foregroundStyle(theme.accent).accessibilityHidden(true)
                        Text(words(item)).foregroundStyle(theme.fgMuted)
                    }
                }
            }
        default:
            Text(words(block.text ?? "")).foregroundStyle(theme.fgMuted)
        }
    }

    /// `**bold**` and `[words](address)` are the only marks these texts have.
    private func words(_ text: String) -> AttributedString {
        (try? AttributedString(markdown: text, options: .init(interpretedSyntax: .inlineOnlyPreservingWhitespace))) ?? AttributedString(text)
    }

    private func load() async {
        do {
            text = try await TrustAPI.text(page, session)
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            failure = error.localizedDescription
        }
    }
}

/// What finishing the first setup accepts. Its links open the page over what is on the screen.
struct LegalNote: View {
    @Environment(\.theme) private var theme
    @State private var page: LegalPage?

    var body: some View {
        Text(words)
            .font(.subheadline)
            .foregroundStyle(theme.fgMuted)
            .tint(theme.fg)
            .environment(\.openURL, OpenURLAction { url in
                page = LegalPage(rawValue: url.lastPathComponent)
                return .handled
            })
            .sheet(item: $page) { page in
                NavigationStack {
                    LegalScreen(page: page)
                        .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Close") { self.page = nil } } }
                }
            }
    }

    private var words: AttributedString {
        let sentence = "By finishing you accept our [terms of service](legal://page/terms). Our [privacy policy](legal://page/privacy) explains what we do with your data."
        guard var text = try? AttributedString(markdown: sentence) else { return AttributedString(sentence) }
        let links = text.runs.filter { $0.link != nil }.map(\.range)
        for range in links {
            text[range].foregroundColor = theme.fg
            text[range].underlineStyle = Text.LineStyle.single
        }
        return text
    }
}
