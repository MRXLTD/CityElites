import DesignSystem
import SwiftUI

/// `GET /past/{code}`
struct PastCollaboration: Decodable, Sendable {
    struct Side: Decodable, Sendable {
        let username: String
        let name: String
        let imageUrl: String?
        let city: String?
        let audience: Int?
        let status: String
        let elite: Bool
    }

    let code: String
    let title: String
    let description: String?
    let images: [String]
    let niches: [String]
    let date: String?
    let brand: Side
    let creator: Side
    let openInvitations: Int
    /// One of its two sides is looking: they have a page of their own about it.
    let mine: Bool
}

/// A past collaboration as everybody may see it (user decision 2026-12-30, picture 10):
/// what it was, who hosted it and who made the content.
struct PastCollaborationScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let code: String
    @State private var past: PastCollaboration?
    @State private var failure: String?

    var body: some View {
        page
            .background(theme.bg)
            .task { await load() }
    }

    @ViewBuilder
    private var page: some View {
        if past == nil, let failure {
            PageScrollView { FormMessage(failure).padding(20) }.topGlass()
        } else {
            PhotoPage(photos: (past?.images ?? []).compactMap(URL.init(string:)), isReady: past != nil, title: past?.title ?? "", eyebrow: past?.brand.name ?? "", facts: facts) {
                if let past { content(past) }
            }
        }
    }

    private var facts: [PhotoCard.Fact] {
        [past?.date.map { .init(BookingText.day($0), systemImage: "calendar") },
         past?.brand.city.map { .init($0, systemImage: "mappin.and.ellipse") }].compactMap { $0 }
    }

    @ViewBuilder
    private func content(_ c: PastCollaboration) -> some View {
        side(tr("Hosted by"), c.brand, [c.brand.status, c.brand.city ?? ""])
        side(tr("Created by"), c.creator, [c.creator.status, c.creator.audience.map { StandingText.audience($0) } ?? ""])
        if c.mine {
            NavigationLink(value: AppRoute.booking(c.code)) { Text(tr("Open booking")) }.buttonStyle(.primary)
        } else if c.openInvitations > 0 {
            NavigationLink(value: AppRoute.profile(c.brand.username)) { Text(tr("\(c.brand.name)’s open invitations")) }.buttonStyle(.primary)
        }
        if c.description?.isEmpty == false || !c.niches.isEmpty {
            VStack(alignment: .leading, spacing: 12) {
                SectionTitle(tr("About"))
                if let words = c.description, !words.isEmpty { Text(words).foregroundStyle(theme.fgMuted) }
                if !c.niches.isEmpty { Text(c.niches.joined(separator: " · ")).controlLabel(size: 11).foregroundStyle(theme.fgMuted) }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }

    private func side(_ label: String, _ p: PastCollaboration.Side, _ line: [String]) -> some View {
        NavigationLink(value: AppRoute.profile(p.username)) {
            Card {
                HStack(spacing: 14) {
                    Avatar(name: p.name, imageURL: p.imageUrl.url, size: 48, elite: p.elite)
                    VStack(alignment: .leading, spacing: 3) {
                        Text(label).controlLabel(size: 10).foregroundStyle(theme.fgMuted)
                        Text(p.name).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg).lineLimit(1)
                        Text(line.filter { !$0.isEmpty }.joined(separator: " · ")).font(.subheadline).foregroundStyle(theme.fgMuted).lineLimit(1)
                    }
                    Spacer(minLength: 8)
                    Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
                }
            }
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityElement(children: .combine)
    }

    private func load() async {
        do {
            guard let api = session.api, session.me != nil else {
                past = Sample.past
                return
            }
            past = try await api.get("past/\(code)")
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
