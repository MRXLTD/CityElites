import DesignSystem
import SwiftUI

/// The About tab in blocks (user decision 2026-12-26; the web's `AboutTab`): their
/// answers, the first on the accent's artwork, what is good to know, and their own words.
/// Only what they filled in; one's own empty page says how to begin.
struct AboutTab: View {
    @Environment(\.theme) private var theme
    @Environment(\.openURL) private var openURL
    let p: Profile

    var body: some View {
        if let about = p.about {
            VStack(alignment: .leading, spacing: 12) {
                ForEach(Array(about.answers.enumerated()), id: \.element.key) { i, x in
                    part { answer(x, first: i == 0) }
                }
                if !about.details.isEmpty || !about.hours.isEmpty || !about.links.isEmpty {
                    part { SectionTitle(tr("Good to know")).padding(.top, about.answers.isEmpty ? 0 : 16) }
                }
                if !about.hours.isEmpty { part { hours(about.hours) } }
                if !about.details.isEmpty { part { facts(about.details) } }
                if !about.links.isEmpty { part { links(about.links) } }
                if let more = about.more { part { own(more) } }
            }
        } else {
            VStack(spacing: 20) {
                EmptyList(systemImage: "pencil", title: tr("Introduce yourself"),
                          message: (p.isBrand ? tr("Answer up to three questions and add what creators should know. Nobody sees this tab until there is something in it.") : tr("Answer up to three questions and add what brands should know. Nobody sees this tab until there is something in it.")))
                NavigationLink(value: AppRoute.about) { Text(tr("Write your About page")) }
                    .buttonStyle(.primary)
            }
        }
    }

    private func answer(_ x: Profile.About.Answer, first: Bool) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(x.question).controlLabel(size: 10).foregroundStyle(first ? theme.actionFg : theme.fgMuted)
            Text(x.answer).displayFont(first ? 24 : 20, relativeTo: .title3).foregroundStyle(first ? theme.actionFg : theme.fg)
        }
        .padding(20)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background { if first { AccentFolds() } else { theme.surface } }
        .clipShape(TokenShape(theme.radius.lg))
        .overlay { if !first { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) } }
        .accessibilityElement(children: .combine)
    }

    /// Two beside each other; one that is left over takes the whole row.
    private func facts(_ all: [Profile.About.Detail]) -> some View {
        VStack(spacing: 12) {
            ForEach(Array(stride(from: 0, to: all.count, by: 2)), id: \.self) { i in
                HStack(alignment: .top, spacing: 12) {
                    detail(all[i])
                    if i + 1 < all.count { detail(all[i + 1]) }
                }
                .fixedSize(horizontal: false, vertical: true)
            }
        }
    }

    private func detail(_ d: Profile.About.Detail) -> some View {
        fact(d.key, d.label) { Text(d.value).foregroundStyle(theme.fg).fixedSize(horizontal: false, vertical: true) }
            .accessibilityElement(children: .combine)
    }

    private func hours(_ all: [Profile.About.Hours]) -> some View {
        fact("hours", tr("Opening hours")) {
            VStack(spacing: 6) {
                ForEach(all, id: \.days) { h in
                    HStack {
                        Text(h.days).foregroundStyle(theme.fg)
                        Spacer(minLength: 12)
                        Text(h.time).foregroundStyle(theme.fgMuted)
                    }
                    .accessibilityElement(children: .combine)
                }
            }
            .padding(.top, 4)
        }
    }

    private func links(_ all: [Profile.About.Link]) -> some View {
        fact("links", tr("Links")) {
            VStack(spacing: 0) {
                ForEach(Array(all.enumerated()), id: \.offset) { i, link in
                    if i > 0 { Divider().overlay(theme.border) }
                    Button { if let url = link.url.asLink { openURL(url) } } label: {
                        HStack {
                            Text(link.name).foregroundStyle(theme.fg).lineLimit(1)
                            Spacer(minLength: 12)
                            Image(systemName: "arrow.up.right").font(.footnote).foregroundStyle(theme.fgMuted)
                        }
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(.isLink)
                }
            }
        }
    }

    private func own(_ text: String) -> some View {
        Card {
            VStack(alignment: .leading, spacing: 8) {
                Text(p.isBrand ? tr("More about us") : tr("More about me")).controlLabel(size: 10).foregroundStyle(theme.fgMuted)
                Text(text).foregroundStyle(theme.fg)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }

    private func fact(_ key: String, _ label: String, @ViewBuilder _ content: () -> some View) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            Image(systemName: AboutLook.symbol(key)).font(.system(size: 18)).foregroundStyle(theme.accent).frame(height: 22).accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 5) {
                Text(label).controlLabel(size: 10).foregroundStyle(theme.fgMuted)
                content()
            }
        }
        .padding(16)
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .topLeading)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }
}

private extension String {
    /// Only web pages: a member typed it.
    var asLink: URL? {
        guard let url = URL(string: self), ["http", "https"].contains(url.scheme?.lowercased() ?? "") else { return nil }
        return url
    }
}
